<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_fetch_me_logout_and_non_admins_are_blocked(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@hackit.test',
            'password' => 'AdminPass123!',
        ]);
        $customer = User::factory()->create([
            'email' => 'buyer@hackit.test',
            'password' => 'BuyerPass123!',
            'role' => UserRole::Customer,
        ]);
        $vendorUser = User::factory()->vendor()->create();
        Vendor::factory()->create(['user_id' => $vendorUser->id]);

        // Customer blocked at admin login
        $this->postJson('/api/admin/auth/login', [
            'email' => 'buyer@hackit.test',
            'password' => 'BuyerPass123!',
        ])->assertForbidden();

        // Admin logs in
        $loginRes = $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@hackit.test',
            'password' => 'AdminPass123!',
        ])->assertOk()
            ->assertJsonStructure(['message', 'user', 'access_token', 'token_type']);

        $token = $loginRes->json('access_token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $admin->id);

        // Admin logout revokes current token
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/admin/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Token lacking 'admin' ability is rejected
        $this->app['auth']->forgetGuards();
        $wrongAbilityToken = $admin->createToken('vendor-only', ['vendor'])->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$wrongAbilityToken)
            ->getJson('/api/admin/dashboard')
            ->assertForbidden();

        // Customer & Vendor cannot hit admin endpoints
        Sanctum::actingAs($customer, ['admin']);
        $this->getJson('/api/admin/dashboard')->assertForbidden();

        Sanctum::actingAs($vendorUser, ['vendor']);
        $this->getJson('/api/admin/dashboard')->assertForbidden();
    }

    public function test_admin_dashboard_returns_platform_overview_metrics(): void
    {
        $admin = User::factory()->admin()->create();
        $approvedVendor = Vendor::factory()->create(['status' => VendorStatus::Approved]);
        $pendingVendor = Vendor::factory()->pending()->create();
        $customer = User::factory()->create(['role' => UserRole::Customer]);

        $product = Product::factory()->forVendor($approvedVendor)->create(['is_active' => true, 'stock' => 4]);
        Product::factory()->forVendor($approvedVendor)->create(['is_active' => false, 'stock' => 0]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'total' => 250.00,
            'status' => OrderStatus::Delivered,
            'payment_status' => PaymentStatus::Paid,
        ]);
        OrderItem::factory()->forProduct($product, 2)->create(['order_id' => $order->id]);

        Sanctum::actingAs($admin, ['admin']);

        $this->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.vendors.total', 2)
            ->assertJsonPath('data.vendors.by_status.approved', 1)
            ->assertJsonPath('data.vendors.by_status.pending', 1)
            ->assertJsonPath('data.products.total', 2)
            ->assertJsonPath('data.products.active', 1)
            ->assertJsonPath('data.products.inactive', 1)
            ->assertJsonPath('data.products.out_of_stock', 1)
            ->assertJsonPath('data.customers.total', 1)
            ->assertJsonPath('data.orders.total', 1)
            ->assertJsonPath('data.orders.paid', 1)
            ->assertJsonPath('data.orders.gross_merchandise_value', 250)
            ->assertJsonCount(1, 'data.pending_vendors')
            ->assertJsonPath('data.pending_vendors.0.id', $pendingVendor->id);
    }

    public function test_admin_can_list_view_approve_reject_suspend_and_unsuspend_vendors(): void
    {
        $admin = User::factory()->admin()->create();
        $vendorUser = User::factory()->vendor()->create(['password' => 'VendorPass123!']);
        $vendor = Vendor::factory()->pending()->create([
            'user_id' => $vendorUser->id,
            'store_name' => 'Nova Mart',
        ]);

        Sanctum::actingAs($admin, ['admin']);

        // Filter pending vendors
        $this->getJson('/api/admin/vendors?status=pending&search=Nova')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $vendor->id);

        // View detail
        $this->getJson("/api/admin/vendors/{$vendor->id}")
            ->assertOk()
            ->assertJsonPath('data.store_name', 'Nova Mart');

        // Approve vendor
        $this->postJson("/api/admin/vendors/{$vendor->id}/approve")
            ->assertOk()
            ->assertJsonPath('vendor.status', VendorStatus::Approved->value);

        $this->assertNotNull($vendor->fresh()->approved_at);

        // Vendor creates active token, then admin suspends vendor -> tokens revoked
        $vendorUser->createToken('vendor-web', ['vendor']);

        $this->postJson("/api/admin/vendors/{$vendor->id}/suspend")
            ->assertOk()
            ->assertJsonPath('vendor.status', VendorStatus::Suspended->value);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Unsuspend vendor
        $this->postJson("/api/admin/vendors/{$vendor->id}/unsuspend")
            ->assertOk()
            ->assertJsonPath('vendor.status', VendorStatus::Approved->value);

        // Reject vendor with reason
        $this->postJson("/api/admin/vendors/{$vendor->id}/reject", [
            'rejection_reason' => 'Business registration mismatch.',
        ])->assertOk()
            ->assertJsonPath('vendor.status', VendorStatus::Rejected->value)
            ->assertJsonPath('vendor.rejection_reason', 'Business registration mismatch.');
    }

    public function test_admin_can_manage_all_products_across_vendors(): void
    {
        $admin = User::factory()->admin()->create();
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $productA = Product::factory()->forVendor($vendorA)->create(['name' => 'Alpha Phone', 'is_active' => true]);
        $productB = Product::factory()->forVendor($vendorB)->create(['name' => 'Beta Laptop', 'is_active' => true]);

        Sanctum::actingAs($admin, ['admin']);

        $this->getJson("/api/admin/products?vendor_id={$vendorA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $productA->id);

        $this->getJson("/api/admin/products/{$productB->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Beta Laptop');

        $this->patchJson("/api/admin/products/{$productB->id}", [
            'price' => 899.99,
        ])->assertOk()
            ->assertJsonPath('product.price', 899.99);

        $this->patchJson("/api/admin/products/{$productB->id}/toggle-status")
            ->assertOk()
            ->assertJsonPath('product.is_active', false);

        $this->deleteJson("/api/admin/products/{$productA->id}")
            ->assertOk();

        $this->assertDatabaseMissing('products', ['id' => $productA->id]);
    }

    public function test_admin_can_list_view_suspend_activate_customers_and_view_orders(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create([
            'name' => 'Lola Adesina',
            'email' => 'lola@example.com',
            'password' => 'LolaPass123!',
            'role' => UserRole::Customer,
        ]);
        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $vendorUser->id]);
        $product = Product::factory()->forVendor($vendor)->create();

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'total' => 180.00,
        ]);
        OrderItem::factory()->forProduct($product, 2)->create(['order_id' => $order->id]);

        $customer->createToken('customer-session');

        Sanctum::actingAs($admin, ['admin']);

        // List customers
        $this->getJson('/api/admin/customers?search=Lola')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.orders_count', 1)
            ->assertJsonPath('data.0.total_spent', 180);

        // Show customer detail
        $this->getJson("/api/admin/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonCount(1, 'data.recent_orders');

        // Non-customer returns 404
        $this->getJson("/api/admin/customers/{$vendorUser->id}")->assertNotFound();

        // Suspend customer revokes tokens and blocks login
        $this->patchJson("/api/admin/customers/{$customer->id}/toggle-status")
            ->assertOk()
            ->assertJsonPath('customer.is_active', false);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/api/login', [
            'email' => 'lola@example.com',
            'password' => 'LolaPass123!',
        ])->assertForbidden();

        // Reactivate customer
        Sanctum::actingAs($admin, ['admin']);
        $this->patchJson("/api/admin/customers/{$customer->id}/toggle-status")
            ->assertOk()
            ->assertJsonPath('customer.is_active', true);

        // Inspect platform orders
        $this->getJson('/api/admin/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $order->id);
    }
}
