<?php

namespace Tests\Feature\Customer;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_checkout_creates_customer_account_order_decrements_stock_and_returns_token(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->forVendor($vendorA)->create([
            'price' => 100.00,
            'stock' => 10,
            'is_active' => true,
        ]);
        $productB = Product::factory()->forVendor($vendorB)->create([
            'price' => 40.00,
            'stock' => 5,
            'is_active' => true,
        ]);

        // Guest adds items to cart
        $cartRes = $this->postJson('/api/cart/items', ['product_id' => $productA->id, 'quantity' => 2]);
        $cartToken = $cartRes->json('cart.cart_token');

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/cart/items', ['product_id' => $productB->id, 'quantity' => 1])
            ->assertOk();

        // Guest fills checkout info including password -> creates account + order in one step
        $checkoutRes = $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/checkout', [
                'customer_name' => 'Chidi Nwosu',
                'customer_email' => 'chidi@example.com',
                'customer_phone' => '+2348011122233',
                'password' => 'MyCheckoutPass123!',
                'shipping_address' => '14 Marina Street',
                'shipping_city' => 'Lagos',
                'shipping_state' => 'Lagos',
                'shipping_country' => 'Nigeria',
                'payment_method' => 'card',
            ]);

        $checkoutRes->assertCreated()
            ->assertJsonStructure([
                'message',
                'order' => ['id', 'order_number', 'status', 'payment_status', 'subtotal', 'total', 'items'],
                'user' => ['id', 'name', 'email', 'role'],
                'access_token',
                'token_type',
            ])
            ->assertJsonPath('user.role', UserRole::Customer->value)
            ->assertJsonPath('order.subtotal', 240)
            ->assertJsonPath('order.total', 240)
            ->assertJsonPath('order.payment_status', PaymentStatus::Pending->value)
            ->assertJsonCount(2, 'order.items');

        $this->assertSame(8, $productA->fresh()->stock);
        $this->assertSame(4, $productB->fresh()->stock);

        // Cart is cleared after checkout
        $token = $checkoutRes->json('access_token');
        $orderId = $checkoutRes->json('order.id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonPath('cart.items_count', 0);

        // Customer can immediately proceed to payment using returned token
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson("/api/customer/orders/{$orderId}/pay")
            ->assertOk()
            ->assertJsonPath('order.payment_status', PaymentStatus::Paid->value);

        // Customer can log in later with the same password and see their orders
        $loginRes = $this->postJson('/api/login', [
            'email' => 'chidi@example.com',
            'password' => 'MyCheckoutPass123!',
        ])->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$loginRes->json('access_token'))
            ->getJson('/api/customer/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderId);
    }

    public function test_guest_checkout_with_existing_email_requires_matching_password(): void
    {
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->forVendor($vendor)->create(['price' => 50.00, 'stock' => 5]);

        $existingUser = User::factory()->create([
            'email' => 'existing@example.com',
            'password' => 'CorrectPass123!',
        ]);

        $cartToken = $this->postJson('/api/cart/items', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->json('cart.cart_token');

        // Wrong password is rejected
        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/checkout', [
                'customer_name' => 'Imposter',
                'customer_email' => 'existing@example.com',
                'password' => 'WrongPassword123!',
                'shipping_address' => '1 Test Road',
                'shipping_city' => 'Abuja',
                'shipping_country' => 'Nigeria',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(5, $product->fresh()->stock);

        // Correct password succeeds and links order to existing user
        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/checkout', [
                'customer_name' => 'Existing Shopper',
                'customer_email' => 'existing@example.com',
                'password' => 'CorrectPass123!',
                'shipping_address' => '1 Test Road',
                'shipping_city' => 'Abuja',
                'shipping_country' => 'Nigeria',
            ])->assertCreated()
            ->assertJsonPath('user.id', $existingUser->id)
            ->assertJsonStructure(['access_token']);
    }

    public function test_authenticated_customer_can_checkout_without_password_and_empty_or_over_stock_rolls_back(): void
    {
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->forVendor($vendor)->create(['price' => 75.00, 'stock' => 2]);

        $user = User::factory()->create(['email' => 'authbuyer@example.com']);
        Sanctum::actingAs($user);

        // Empty cart checkout fails
        $this->postJson('/api/checkout', [
            'shipping_address' => '22 Ring Road',
            'shipping_city' => 'Ibadan',
            'shipping_country' => 'Nigeria',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['cart']);

        // Add 2 to cart, then stock drops to 1 before checkout
        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 2])->assertOk();
        $product->update(['stock' => 1]);

        $this->postJson('/api/checkout', [
            'shipping_address' => '22 Ring Road',
            'shipping_city' => 'Ibadan',
            'shipping_country' => 'Nigeria',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['cart']);

        // Adjust cart to 1 and checkout cleanly without password
        $cartItemId = $this->getJson('/api/cart')->json('cart.items.0.id');
        $this->patchJson("/api/cart/items/{$cartItemId}", ['quantity' => 1])->assertOk();

        $this->postJson('/api/checkout', [
            'shipping_address' => '22 Ring Road',
            'shipping_city' => 'Ibadan',
            'shipping_country' => 'Nigeria',
        ])->assertCreated()
            ->assertJsonPath('order.status', OrderStatus::Pending->value)
            ->assertJsonMissingPath('access_token');

        $this->assertSame(0, $product->fresh()->stock);
    }
}
