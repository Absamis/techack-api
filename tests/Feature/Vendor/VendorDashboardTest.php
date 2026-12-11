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

class VendorDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_and_non_approved_vendors_cannot_access_dashboard(): void
    {
        $this->getJson('/api/vendor/dashboard')->assertUnauthorized();

        $customer = User::factory()->create(['role' => UserRole::Customer]);
        Sanctum::actingAs($customer, ['vendor']);
        $this->getJson('/api/vendor/dashboard')->assertForbidden();

        $pendingUser = User::factory()->vendor()->create();
        Vendor::factory()->pending()->create(['user_id' => $pendingUser->id]);
        Sanctum::actingAs($pendingUser, ['vendor']);
        $this->getJson('/api/vendor/dashboard')->assertForbidden();
    }

    public function test_dashboard_returns_vendor_scoped_kpis_ignoring_other_vendors_unpaid_and_cancelled_items(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $vendorUser->id]);

        $otherVendor = Vendor::factory()->create();

        $productA = Product::factory()->forVendor($vendor)->create([
            'name' => 'Alpha Headphones',
            'price' => 100.00,
            'stock' => 2,
            'is_active' => true,
        ]);
        $productB = Product::factory()->forVendor($vendor)->create([
            'name' => 'Beta Charger',
            'price' => 50.00,
            'stock' => 20,
            'is_active' => true,
        ]);
        Product::factory()->forVendor($vendor)->create([
            'name' => 'Out Of Stock Cable',
            'price' => 15.00,
            'stock' => 0,
            'is_active' => true,
        ]);
        Product::factory()->forVendor($vendor)->create([
            'name' => 'Draft Item',
            'price' => 30.00,
            'stock' => 10,
            'is_active' => false,
        ]);

        $otherProduct = Product::factory()->forVendor($otherVendor)->create(['price' => 999.00]);

        // Multi-vendor paid order (recent)
        $sharedOrder = Order::factory()->create([
            'order_number' => 'ORD-SHARED-1',
            'payment_status' => PaymentStatus::Paid,
            'status' => OrderStatus::Processing,
            'placed_at' => Carbon::now()->subDays(2),
        ]);
        OrderItem::factory()->forProduct($productA, 2)->create([
            'order_id' => $sharedOrder->id,
            'fulfillment_status' => OrderStatus::Delivered,
        ]); // 200.00
        OrderItem::factory()->forProduct($otherProduct, 1)->create([
            'order_id' => $sharedOrder->id,
            'fulfillment_status' => OrderStatus::Delivered,
        ]); // 999.00 for other vendor — must NOT leak

        // Second paid order with one active item and one cancelled item
        $secondOrder = Order::factory()->create([
            'order_number' => 'ORD-SECOND-2',
            'payment_status' => PaymentStatus::Paid,
            'status' => OrderStatus::Pending,
            'placed_at' => Carbon::now()->subDay(),
        ]);
        OrderItem::factory()->forProduct($productB, 1)->create([
            'order_id' => $secondOrder->id,
            'fulfillment_status' => OrderStatus::Pending,
        ]); // 50.00
        OrderItem::factory()->forProduct($productA, 1)->create([
            'order_id' => $secondOrder->id,
            'fulfillment_status' => OrderStatus::Cancelled,
        ]); // excluded from revenue

        // Unpaid order (counted in total/pending orders, NOT in revenue/units sold)
        $unpaidOrder = Order::factory()->unpaid()->create([
            'order_number' => 'ORD-UNPAID-3',
            'placed_at' => Carbon::now(),
        ]);
        OrderItem::factory()->forProduct($productB, 3)->create([
            'order_id' => $unpaidOrder->id,
            'fulfillment_status' => OrderStatus::Pending,
        ]);

        // Old paid order outside 30d window (counted in all_time_revenue only)
        $oldOrder = Order::factory()->create([
            'payment_status' => PaymentStatus::Paid,
            'placed_at' => Carbon::now()->subDays(60),
        ]);
        OrderItem::factory()->forProduct($productB, 2)->create([
            'order_id' => $oldOrder->id,
            'fulfillment_status' => OrderStatus::Delivered,
        ]); // 100.00

        Sanctum::actingAs($vendorUser, ['vendor']);

        $response = $this->getJson('/api/vendor/dashboard?period=30d&low_stock_threshold=5');

        $response->assertOk()
            ->assertJsonPath('data.period.key', '30d')
            ->assertJsonPath('data.summary.total_revenue', 250)
            ->assertJsonPath('data.summary.all_time_revenue', 350)
            ->assertJsonPath('data.summary.total_orders', 3)
            ->assertJsonPath('data.summary.pending_orders', 2)
            ->assertJsonPath('data.summary.total_units_sold', 3)
            ->assertJsonPath('data.summary.average_order_value', 125)
            ->assertJsonPath('data.products_summary.total_products', 4)
            ->assertJsonPath('data.products_summary.active_products', 3)
            ->assertJsonPath('data.products_summary.inactive_products', 1)
            ->assertJsonPath('data.products_summary.out_of_stock_products', 1)
            ->assertJsonPath('data.products_summary.low_stock_products', 1)
            ->assertJsonPath('data.orders_by_status.pending', 2)
            ->assertJsonPath('data.orders_by_status.delivered', 1)
            ->assertJsonPath('data.orders_by_status.cancelled', 1)
            ->assertJsonCount(2, 'data.top_products')
            ->assertJsonPath('data.top_products.0.name', 'Alpha Headphones')
            ->assertJsonPath('data.top_products.0.revenue', 200)
            ->assertJsonCount(2, 'data.low_stock_alerts')
            ->assertJsonPath('data.low_stock_alerts.0.name', 'Out Of Stock Cable')
            ->assertJsonCount(4, 'data.recent_orders');

        // Verify shared order in recent_orders only includes this vendor's subtotal (200.00), not 1199.00
        $recentOrders = collect($response->json('data.recent_orders'));
        $sharedEntry = $recentOrders->firstWhere('order_number', 'ORD-SHARED-1');

        $this->assertNotNull($sharedEntry);
        $this->assertEquals(200, $sharedEntry['vendor_subtotal']);
        $this->assertSame(2, $sharedEntry['items_count']);
    }

    public function test_dashboard_supports_custom_date_range_and_validates_filters(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $vendorUser->id]);
        $product = Product::factory()->forVendor($vendor)->create(['price' => 40.00]);

        $inRangeOrder = Order::factory()->create([
            'payment_status' => PaymentStatus::Paid,
            'placed_at' => Carbon::parse('2026-10-15 12:00:00'),
        ]);
        OrderItem::factory()->forProduct($product, 2)->create([
            'order_id' => $inRangeOrder->id,
            'fulfillment_status' => OrderStatus::Delivered,
        ]);

        $outOfRangeOrder = Order::factory()->create([
            'payment_status' => PaymentStatus::Paid,
            'placed_at' => Carbon::parse('2026-09-01 12:00:00'),
        ]);
        OrderItem::factory()->forProduct($product, 5)->create([
            'order_id' => $outOfRangeOrder->id,
            'fulfillment_status' => OrderStatus::Delivered,
        ]);

        Sanctum::actingAs($vendorUser, ['vendor']);

        $this->getJson('/api/vendor/dashboard?period=custom&start_date=2026-10-01&end_date=2026-10-31')
            ->assertOk()
            ->assertJsonPath('data.period.key', 'custom')
            ->assertJsonPath('data.summary.total_revenue', 80)
            ->assertJsonPath('data.summary.all_time_revenue', 280)
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonCount(1, 'data.revenue_chart');

        $this->getJson('/api/vendor/dashboard?period=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period']);

        $this->getJson('/api/vendor/dashboard?period=custom')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_date', 'end_date']);
    }
}
