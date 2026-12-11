<?php

namespace Tests\Feature\Vendor;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VendorProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_and_non_approved_vendors_cannot_access_vendor_products(): void
    {
        $this->getJson('/api/vendor/products')->assertUnauthorized();

        $customer = User::factory()->create(['role' => UserRole::Customer]);
        Sanctum::actingAs($customer, ['vendor']);
        $this->getJson('/api/vendor/products')->assertForbidden();

        $pendingUser = User::factory()->vendor()->create();
        Vendor::factory()->pending()->create(['user_id' => $pendingUser->id]);
        Sanctum::actingAs($pendingUser, ['vendor']);
        $this->getJson('/api/vendor/products')->assertForbidden();
    }

    public function test_vendor_can_list_and_filter_only_their_own_products(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $vendorUser->id]);
        $otherVendor = Vendor::factory()->create();

        Product::factory()->forVendor($vendor)->create([
            'name' => 'Pro Gaming Mouse',
            'sku' => 'MOUSE-001',
            'category' => 'Electronics',
            'price' => 75.00,
            'stock' => 25,
            'is_active' => true,
        ]);
        Product::factory()->forVendor($vendor)->create([
            'name' => 'USB-C Hub',
            'sku' => 'HUB-002',
            'category' => 'Electronics',
            'price' => 45.00,
            'stock' => 3,
            'is_active' => true,
        ]);
        Product::factory()->forVendor($vendor)->create([
            'name' => 'Cotton T-Shirt',
            'sku' => 'SHIRT-003',
            'category' => 'Clothing',
            'price' => 20.00,
            'stock' => 0,
            'is_active' => false,
        ]);

        // Another vendor's product must never appear
        Product::factory()->forVendor($otherVendor)->create([
            'name' => 'Other Vendor Mouse',
            'category' => 'Electronics',
        ]);

        Sanctum::actingAs($vendorUser, ['vendor']);

        $this->getJson('/api/vendor/products')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonMissing(['name' => 'Other Vendor Mouse']);

        // Search by SKU
        $this->getJson('/api/vendor/products?search=HUB-002')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'USB-C Hub']);

        // Filter by stock_status=low_stock
        $this->getJson('/api/vendor/products?stock_status=low_stock&low_stock_threshold=5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'USB-C Hub']);

        // Filter by stock_status=out_of_stock and is_active=0
        $this->getJson('/api/vendor/products?stock_status=out_of_stock&is_active=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'Cotton T-Shirt']);
    }

    public function test_vendor_can_create_product_with_catalog_fields_and_vendor_scoped_sku(): void
    {
        $vendorAUser = User::factory()->vendor()->create();
        $vendorA = Vendor::factory()->create(['user_id' => $vendorAUser->id]);

        $vendorBUser = User::factory()->vendor()->create();
        $vendorB = Vendor::factory()->create(['user_id' => $vendorBUser->id]);

        Sanctum::actingAs($vendorAUser, ['vendor']);

        $response = $this->postJson('/api/vendor/products', [
            'name' => 'Studio Monitor Speaker',
            'sku' => 'SKU-SPK-01',
            'description' => 'Active reference monitor.',
            'price' => 299.99,
            'compare_at_price' => 349.99,
            'stock' => 12,
            'category' => 'Audio',
            'image_url' => 'https://example.com/images/speaker-main.jpg',
            'images' => [
                'https://example.com/images/speaker-1.jpg',
                'https://example.com/images/speaker-2.jpg',
            ],
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('product.vendor_id', $vendorA->id)
            ->assertJsonPath('product.user_id', $vendorAUser->id)
            ->assertJsonPath('product.slug', 'studio-monitor-speaker')
            ->assertJsonPath('product.sku', 'SKU-SPK-01')
            ->assertJsonPath('product.compare_at_price', 349.99)
            ->assertJsonCount(2, 'product.images');

        // Duplicate SKU for the SAME vendor fails
        $this->postJson('/api/vendor/products', [
            'name' => 'Another Speaker',
            'sku' => 'SKU-SPK-01',
            'price' => 150.00,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['sku']);

        // Same SKU for a DIFFERENT vendor succeeds
        Sanctum::actingAs($vendorBUser, ['vendor']);
        $this->postJson('/api/vendor/products', [
            'name' => 'Vendor B Speaker',
            'sku' => 'SKU-SPK-01',
            'price' => 199.00,
        ])->assertCreated()
            ->assertJsonPath('product.vendor_id', $vendorB->id);
    }

    public function test_vendor_product_validates_compare_at_price_and_update_partial_pricing(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $vendorUser->id]);
        $product = Product::factory()->forVendor($vendor)->create([
            'price' => 100.00,
            'compare_at_price' => 120.00,
        ]);

        Sanctum::actingAs($vendorUser, ['vendor']);

        $this->postJson('/api/vendor/products', [
            'name' => 'Bad Pricing Item',
            'price' => 100.00,
            'compare_at_price' => 80.00,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['compare_at_price']);

        // Partial PATCH where compare_at_price is lower than existing price
        $this->patchJson("/api/vendor/products/{$product->id}", [
            'compare_at_price' => 90.00,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['compare_at_price']);
    }

    public function test_vendor_can_view_update_adjust_stock_toggle_status_and_delete_own_product(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $vendorUser->id]);
        $product = Product::factory()->forVendor($vendor)->create([
            'name' => 'Desk Lamp',
            'sku' => 'LAMP-1',
            'price' => 40.00,
            'stock' => 10,
            'is_active' => true,
        ]);

        Sanctum::actingAs($vendorUser, ['vendor']);

        // Show (supports slug or ID via Product::resolveRouteBinding)
        $this->getJson("/api/vendor/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.id', $product->id);

        // Update
        $this->patchJson("/api/vendor/products/{$product->id}", [
            'name' => 'LED Desk Lamp',
            'price' => 49.50,
            'sku' => 'LAMP-1',
        ])->assertOk()
            ->assertJsonPath('product.name', 'LED Desk Lamp')
            ->assertJsonPath('product.slug', 'led-desk-lamp')
            ->assertJsonPath('product.price', 49.5);

        // Adjust stock by delta
        $this->patchJson("/api/vendor/products/{$product->id}/stock", [
            'adjustment' => -4,
        ])->assertOk()
            ->assertJsonPath('product.stock', 6);

        // Reject adjustment that makes stock negative
        $this->patchJson("/api/vendor/products/{$product->id}/stock", [
            'adjustment' => -10,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['adjustment']);

        // Set exact stock
        $this->patchJson("/api/vendor/products/{$product->id}/stock", [
            'stock' => 25,
        ])->assertOk()
            ->assertJsonPath('product.stock', 25);

        // Toggle active status
        $this->patchJson("/api/vendor/products/{$product->id}/toggle-status")
            ->assertOk()
            ->assertJsonPath('product.is_active', false);

        // Delete
        $this->deleteJson("/api/vendor/products/{$product->id}")
            ->assertOk();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_vendor_cannot_access_or_modify_another_vendors_product(): void
    {
        $ownerUser = User::factory()->vendor()->create();
        $ownerVendor = Vendor::factory()->create(['user_id' => $ownerUser->id]);
        $product = Product::factory()->forVendor($ownerVendor)->create(['stock' => 10]);

        $otherVendorUser = User::factory()->vendor()->create();
        Vendor::factory()->create(['user_id' => $otherVendorUser->id]);

        Sanctum::actingAs($otherVendorUser, ['vendor']);

        $this->getJson("/api/vendor/products/{$product->id}")->assertForbidden();
        $this->patchJson("/api/vendor/products/{$product->id}", ['name' => 'Hijacked'])->assertForbidden();
        $this->patchJson("/api/vendor/products/{$product->id}/stock", ['stock' => 0])->assertForbidden();
        $this->patchJson("/api/vendor/products/{$product->id}/toggle-status")->assertForbidden();
        $this->deleteJson("/api/vendor/products/{$product->id}")->assertForbidden();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 10,
        ]);
    }
}
