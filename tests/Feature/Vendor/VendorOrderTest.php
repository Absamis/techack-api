<?php

namespace Tests\Feature\Vendor;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VendorOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_and_non_approved_vendors_cannot_access_orders(): void
    {
        $this->getJson('/api/vendor/orders')->assertUnauthorized();

        $customer = User::factory()->create(['role' => UserRole::Customer]);
        Sanctum::actingAs($customer, ['vendor']);
        $this->getJson('/api/vendor/orders')->assertForbidden();

        $pendingUser = User::factory()->vendor()->create();
        Vendor::factory()->pending()->create(['user_id' => $pendingUser->id]);
        Sanctum::actingAs($pendingUser, ['vendor']);
        $this->getJson('/api/vendor/orders')->assertForbidden();
    }

    public function test_vendor_can_list_and_filter_only_orders_containing_their_items(): void
    {
        $vendorAUser = User::factory()->vendor()->create();
        $vendorA = Vendor::factory()->create(['user_id' => $vendorAUser->id]);
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->forVendor($vendorA)->create(['price' => 50.00]);
        $productB = Product::factory()->forVendor($vendorB)->create(['price' => 200.00]);

        // Shared order containing items from Vendor A and Vendor B
        $sharedOrder = Order::factory()->create([
            'order_number' => 'ORD-SHARED-100',
            'customer_name' => 'Tunde Bakare',
            'payment_status' => PaymentStatus::Paid,
            'placed_at' => Carbon::parse('2026-12-05 10:00:00'),
        ]);
        OrderItem::factory()->forProduct($productA, 2)->create([
            'order_id' => $sharedOrder->id,
            'fulfillment_status' => OrderStatus::Pending,
        ]); // 100.00
        OrderItem::factory()->forProduct($productB, 1)->create([
            'order_id' => $sharedOrder->id,
            'fulfillment_status' => OrderStatus::Delivered,
        ]); // 200.00 for Vendor B — hidden from Vendor A

        // Vendor A shipped order
        $shippedOrder = Order::factory()->create([
            'order_number' => 'ORD-SHIP-200',
            'customer_name' => 'Grace Okafor',
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => Carbon::parse('2026-12-10 10:00:00'),
        ]);
        OrderItem::factory()->forProduct($productA, 1)->create([
            'order_id' => $shippedOrder->id,
            'fulfillment_status' => OrderStatus::Shipped,
        ]);

        // Order belonging exclusively to Vendor B
        $otherOnlyOrder = Order::factory()->create(['order_number' => 'ORD-OTHER-300']);
        OrderItem::factory()->forProduct($productB, 1)->create(['order_id' => $otherOnlyOrder->id]);

        Sanctum::actingAs($vendorAUser, ['vendor']);

        $response = $this->getJson('/api/vendor/orders');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['order_number' => 'ORD-OTHER-300']);

        $sharedPayload = collect($response->json('data'))->firstWhere('order_number', 'ORD-SHARED-100');
        $this->assertNotNull($sharedPayload);
        $this->assertEquals(100, $sharedPayload['vendor_subtotal']);
        $this->assertSame(2, $sharedPayload['vendor_items_count']);
        $this->assertCount(1, $sharedPayload['items']);

        // Filter by search
        $this->getJson('/api/vendor/orders?search=Grace')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_number', 'ORD-SHIP-200');

        // Filter by status and payment_status
        $this->getJson('/api/vendor/orders?status=pending&payment_status=paid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_number', 'ORD-SHARED-100');
    }

    public function test_vendor_can_view_own_order_by_number_and_cannot_view_another_vendors_order(): void
    {
        $vendorAUser = User::factory()->vendor()->create();
        $vendorA = Vendor::factory()->create(['user_id' => $vendorAUser->id]);
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->forVendor($vendorA)->create(['price' => 30.00]);
        $productB = Product::factory()->forVendor($vendorB)->create(['price' => 80.00]);

        $orderA = Order::factory()->create(['order_number' => 'ORD-ALPHA-1']);
        OrderItem::factory()->forProduct($productA, 3)->create(['order_id' => $orderA->id]);

        $orderB = Order::factory()->create(['order_number' => 'ORD-BETA-2']);
        OrderItem::factory()->forProduct($productB, 1)->create(['order_id' => $orderB->id]);

        Sanctum::actingAs($vendorAUser, ['vendor']);

        $this->getJson('/api/vendor/orders/ORD-ALPHA-1')
            ->assertOk()
            ->assertJsonPath('data.id', $orderA->id)
            ->assertJsonPath('data.vendor_subtotal', 90);

        $this->getJson("/api/vendor/orders/{$orderB->id}")
            ->assertForbidden();
    }

    public function test_vendor_can_progress_fulfillment_with_tracking_and_sync_parent_order_status(): void
    {
        $vendorAUser = User::factory()->vendor()->create();
        $vendorA = Vendor::factory()->create(['user_id' => $vendorAUser->id]);
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->forVendor($vendorA)->create(['price' => 45.00]);
        $productB = Product::factory()->forVendor($vendorB)->create(['price' => 60.00]);

        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        $itemA = OrderItem::factory()->forProduct($productA, 1)->create([
            'order_id' => $order->id,
            'fulfillment_status' => OrderStatus::Pending,
        ]);
        $itemB = OrderItem::factory()->forProduct($productB, 1)->create([
            'order_id' => $order->id,
            'fulfillment_status' => OrderStatus::Delivered,
        ]);

        Sanctum::actingAs($vendorAUser, ['vendor']);

        // Confirm -> Processing -> Shipped -> Delivered
        $this->patchJson("/api/vendor/orders/{$order->id}/status", [
            'status' => OrderStatus::Confirmed->value,
        ])->assertOk()
            ->assertJsonPath('order.items.0.fulfillment_status', OrderStatus::Confirmed->value);

        $this->patchJson("/api/vendor/orders/{$order->id}/status", [
            'status' => OrderStatus::Shipped->value,
            'tracking_number' => 'TRK-987654',
            'carrier' => 'DHL Express',
        ])->assertOk()
            ->assertJsonPath('order.items.0.fulfillment_status', OrderStatus::Shipped->value)
            ->assertJsonPath('order.items.0.tracking_number', 'TRK-987654')
            ->assertJsonPath('order.items.0.carrier', 'DHL Express')
            ->assertJsonPath('order.status', OrderStatus::Shipped->value);

        $this->assertNotNull($itemA->fresh()->shipped_at);
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);

        $this->patchJson("/api/vendor/orders/{$order->id}/items/{$itemA->id}/status", [
            'status' => OrderStatus::Delivered->value,
        ])->assertOk()
            ->assertJsonPath('order.items.0.fulfillment_status', OrderStatus::Delivered->value)
            ->assertJsonPath('order.status', OrderStatus::Delivered->value);

        $this->assertNotNull($itemA->fresh()->delivered_at);
        // Vendor B's item remained untouched
        $this->assertSame(OrderStatus::Delivered, $itemB->fresh()->fulfillment_status);
    }

    public function test_cancelling_order_item_restores_product_stock_and_rejects_invalid_transitions(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $vendorUser->id]);
        $product = Product::factory()->forVendor($vendor)->create(['stock' => 7]);

        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        $item = OrderItem::factory()->forProduct($product, 3)->create([
            'order_id' => $order->id,
            'fulfillment_status' => OrderStatus::Pending,
        ]);

        Sanctum::actingAs($vendorUser, ['vendor']);

        $this->patchJson("/api/vendor/orders/{$order->id}/status", [
            'status' => OrderStatus::Cancelled->value,
            'cancellation_reason' => 'Out of stock in local warehouse.',
        ])->assertOk()
            ->assertJsonPath('order.items.0.fulfillment_status', OrderStatus::Cancelled->value)
            ->assertJsonPath('order.items.0.cancellation_reason', 'Out of stock in local warehouse.')
            ->assertJsonPath('order.status', OrderStatus::Cancelled->value);

        // Stock restored from 7 to 10
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertNotNull($item->fresh()->cancelled_at);

        // Re-cancelling or shipping a cancelled item is rejected without touching stock
        $this->patchJson("/api/vendor/orders/{$order->id}/status", [
            'status' => OrderStatus::Cancelled->value,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->patchJson("/api/vendor/orders/{$order->id}/status", [
            'status' => OrderStatus::Shipped->value,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_vendor_cannot_update_another_vendors_order_or_item(): void
    {
        $vendorAUser = User::factory()->vendor()->create();
        $vendorA = Vendor::factory()->create(['user_id' => $vendorAUser->id]);

        $vendorBUser = User::factory()->vendor()->create();
        $vendorB = Vendor::factory()->create(['user_id' => $vendorBUser->id]);

        $productA = Product::factory()->forVendor($vendorA)->create();
        $productB = Product::factory()->forVendor($vendorB)->create();

        $sharedOrder = Order::factory()->create();
        $itemA = OrderItem::factory()->forProduct($productA, 1)->create(['order_id' => $sharedOrder->id]);
        $itemB = OrderItem::factory()->forProduct($productB, 1)->create(['order_id' => $sharedOrder->id]);

        $otherOrder = Order::factory()->create();
        $otherItem = OrderItem::factory()->forProduct($productB, 1)->create(['order_id' => $otherOrder->id]);

        Sanctum::actingAs($vendorAUser, ['vendor']);

        // Cannot update order with no items belonging to Vendor A
        $this->patchJson("/api/vendor/orders/{$otherOrder->id}/status", [
            'status' => OrderStatus::Confirmed->value,
        ])->assertForbidden();

        // Cannot pass Vendor B's item_id in Vendor A's request on a shared order
        $this->patchJson("/api/vendor/orders/{$sharedOrder->id}/status", [
            'status' => OrderStatus::Confirmed->value,
            'item_ids' => [$itemB->id],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['item_ids']);

        // Cannot directly update Vendor B's order item endpoint
        $this->patchJson("/api/vendor/orders/{$sharedOrder->id}/items/{$itemB->id}/status", [
            'status' => OrderStatus::Confirmed->value,
        ])->assertForbidden();

        // Mismatched order + item returns 404
        $this->patchJson("/api/vendor/orders/{$sharedOrder->id}/items/{$otherItem->id}/status", [
            'status' => OrderStatus::Confirmed->value,
        ])->assertNotFound();

        $this->assertSame(OrderStatus::Pending, $itemA->fresh()->fulfillment_status);
        $this->assertSame(OrderStatus::Pending, $itemB->fresh()->fulfillment_status);
    }
}
