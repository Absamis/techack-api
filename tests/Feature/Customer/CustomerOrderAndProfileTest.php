<?php

namespace Tests\Feature\Customer;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerOrderAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_list_view_pay_and_cancel_own_orders_but_not_others(): void
    {
        $customer = User::factory()->create();
        $otherCustomer = User::factory()->create();

        $vendor = Vendor::factory()->create();
        $product = Product::factory()->forVendor($vendor)->create(['stock' => 5, 'price' => 60.00]);

        $paidOrder = Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-CUST-1',
            'status' => OrderStatus::Pending,
            'payment_status' => PaymentStatus::Pending,
        ]);
        OrderItem::factory()->forProduct($product, 2)->create([
            'order_id' => $paidOrder->id,
            'fulfillment_status' => OrderStatus::Pending,
        ]);

        $shippedOrder = Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-CUST-2',
            'status' => OrderStatus::Shipped,
            'payment_status' => PaymentStatus::Paid,
        ]);
        OrderItem::factory()->forProduct($product, 1)->create([
            'order_id' => $shippedOrder->id,
            'fulfillment_status' => OrderStatus::Shipped,
        ]);

        $otherOrder = Order::factory()->create(['user_id' => $otherCustomer->id]);

        Sanctum::actingAs($customer);

        // List own orders only
        $this->getJson('/api/customer/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // View by order number
        $this->getJson('/api/customer/orders/ORD-CUST-1')
            ->assertOk()
            ->assertJsonPath('data.id', $paidOrder->id);

        // Cannot view, pay, or cancel another customer's order
        $this->getJson("/api/customer/orders/{$otherOrder->id}")->assertForbidden();
        $this->postJson("/api/customer/orders/{$otherOrder->id}/pay")->assertForbidden();
        $this->postJson("/api/customer/orders/{$otherOrder->id}/cancel")->assertForbidden();

        // Pay pending order
        $this->postJson("/api/customer/orders/{$paidOrder->id}/pay", [
            'payment_method' => 'bank_transfer',
        ])->assertOk()
            ->assertJsonPath('order.payment_status', PaymentStatus::Paid->value)
            ->assertJsonPath('order.payment_method', 'bank_transfer');

        // Paying again fails
        $this->postJson("/api/customer/orders/{$paidOrder->id}/pay")
            ->assertUnprocessable();

        // Cancel paid pending order -> restores stock and marks payment refunded
        $this->postJson("/api/customer/orders/{$paidOrder->id}/cancel")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Cancelled->value)
            ->assertJsonPath('order.payment_status', PaymentStatus::Refunded->value);

        $this->assertSame(7, $product->fresh()->stock);

        // Cannot cancel shipped order
        $this->postJson("/api/customer/orders/{$shippedOrder->id}/cancel")
            ->assertUnprocessable();
    }

    public function test_customer_can_view_update_profile_and_change_password(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'oldbuyer@example.com',
            'password' => 'OldSecret123!',
            'email_verified_at' => now(),
        ]);

        $currentToken = $user->createToken('web')->plainTextToken;
        $user->createToken('mobile');

        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->getJson('/api/customer/profile')
            ->assertOk()
            ->assertJsonPath('user.email', 'oldbuyer@example.com');

        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->patchJson('/api/customer/profile', [
                'name' => 'New Name',
                'email' => 'newbuyer@example.com',
                'phone' => '+2348055566677',
            ])->assertOk()
            ->assertJsonPath('user.name', 'New Name')
            ->assertJsonPath('user.email', 'newbuyer@example.com')
            ->assertJsonPath('user.phone', '+2348055566677');

        $this->assertNull($user->fresh()->email_verified_at);

        // Change password revokes other tokens
        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->postJson('/api/customer/profile/change-password', [
                'current_password' => 'OldSecret123!',
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
            ])->assertOk();

        $this->assertTrue(Hash::check('NewSecret123!', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }
}
