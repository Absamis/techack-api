<?php

namespace Tests\Feature\Customer;

use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CartTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_product_browsing_supports_vendor_slug_in_stock_and_hides_inactive_show(): void
    {
        $vendor = Vendor::factory()->create(['store_name' => 'Gizmo Hub', 'slug' => 'gizmo-hub']);

        $inStock = Product::factory()->forVendor($vendor)->create([
            'name' => 'Smart Watch',
            'stock' => 10,
            'is_active' => true,
        ]);
        Product::factory()->forVendor($vendor)->create([
            'name' => 'Sold Out Watch',
            'stock' => 0,
            'is_active' => true,
        ]);
        $inactive = Product::factory()->forVendor($vendor)->create([
            'name' => 'Hidden Watch',
            'stock' => 5,
            'is_active' => false,
        ]);

        $this->getJson('/api/products?vendor_slug=gizmo-hub&in_stock=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inStock->id)
            ->assertJsonPath('data.0.vendor.store_name', 'Gizmo Hub');

        $this->getJson("/api/products/{$inStock->slug}")
            ->assertOk()
            ->assertJsonPath('data.vendor.slug', 'gizmo-hub');

        $this->getJson("/api/products/{$inactive->id}")
            ->assertNotFound();
    }

    public function test_guest_can_add_update_remove_and_clear_cart_using_cart_token(): void
    {
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->forVendor($vendor)->create([
            'price' => 25.00,
            'stock' => 5,
            'is_active' => true,
        ]);

        // Initial add creates a guest cart and returns cart_token
        $addResponse = $this->postJson('/api/cart/items', [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $addResponse->assertOk()
            ->assertJsonPath('cart.items_count', 2)
            ->assertJsonPath('cart.subtotal', 50);

        $cartToken = $addResponse->json('cart.cart_token');
        $itemId = $addResponse->json('cart.items.0.id');
        $this->assertNotEmpty($cartToken);

        // Exceeding stock is rejected
        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/cart/items', [
                'product_id' => $product->id,
                'quantity' => 4,
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);

        // Update item quantity
        $this->withHeader('X-Cart-Token', $cartToken)
            ->patchJson("/api/cart/items/{$itemId}", ['quantity' => 4])
            ->assertOk()
            ->assertJsonPath('cart.items_count', 4)
            ->assertJsonPath('cart.subtotal', 100);

        // Another guest token cannot modify this cart item
        $this->withHeader('X-Cart-Token', 'wrong-token')
            ->patchJson("/api/cart/items/{$itemId}", ['quantity' => 1])
            ->assertForbidden();

        // Remove item
        $this->withHeader('X-Cart-Token', $cartToken)
            ->deleteJson("/api/cart/items/{$itemId}")
            ->assertOk()
            ->assertJsonPath('cart.items_count', 0)
            ->assertJsonCount(0, 'cart.items');

        // Re-add and clear cart
        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk();

        $this->withHeader('X-Cart-Token', $cartToken)
            ->deleteJson('/api/cart')
            ->assertOk()
            ->assertJsonPath('cart.items_count', 0);
    }

    public function test_guest_cart_merges_automatically_on_login_clamping_to_stock(): void
    {
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->forVendor($vendor)->create(['price' => 30.00, 'stock' => 4]);

        $user = User::factory()->create([
            'email' => 'shopper@example.com',
            'password' => 'Secret123!',
        ]);

        // Authenticated user already has 2 in cart
        Sanctum::actingAs($user);
        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 2])->assertOk();

        // Guest adds 3 of the same product in another session
        $this->app['auth']->forgetGuards();
        $guestRes = $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 3]);
        $guestToken = $guestRes->json('cart.cart_token');

        // Logging in with X-Cart-Token merges & clamps total quantity to stock (4)
        $loginRes = $this->withHeader('X-Cart-Token', $guestToken)
            ->postJson('/api/login', [
                'email' => 'shopper@example.com',
                'password' => 'Secret123!',
            ]);
        $loginRes->assertOk();

        $token = $loginRes->json('access_token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonPath('cart.items_count', 4)
            ->assertJsonPath('cart.subtotal', 120);

        $this->assertDatabaseMissing('carts', ['cart_token' => $guestToken]);
    }
}
