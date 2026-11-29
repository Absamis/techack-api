<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_fetch_products_publicly(): void
    {
        Product::factory()->count(3)->create(['is_active' => true]);

        $response = $this->getJson('/api/products');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'slug',
                        'description',
                        'price',
                        'stock',
                        'category',
                        'image_url',
                        'is_active',
                    ],
                ],
                'links',
                'meta',
            ]);

        // Also test the /api/public/products endpoint
        $publicAliasResponse = $this->getJson('/api/public/products');
        $publicAliasResponse->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_inactive_products_are_hidden_from_public_fetch(): void
    {
        Product::factory()->create(['name' => 'Active Item', 'is_active' => true]);
        Product::factory()->create(['name' => 'Hidden Item', 'is_active' => false]);

        $response = $this->getJson('/api/products');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'Active Item'])
            ->assertJsonMissing(['name' => 'Hidden Item']);
    }

    public function test_can_filter_products_by_category_and_search(): void
    {
        Product::factory()->create([
            'name' => 'Wireless Keyboard',
            'category' => 'Electronics',
            'price' => 50.00,
            'is_active' => true,
        ]);
        Product::factory()->create([
            'name' => 'Programming Guide',
            'category' => 'Books',
            'price' => 30.00,
            'is_active' => true,
        ]);

        // Search test
        $searchResponse = $this->getJson('/api/products?search=Keyboard');
        $searchResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'Wireless Keyboard']);

        // Category filter test
        $categoryResponse = $this->getJson('/api/products?category=Books');
        $categoryResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'Programming Guide']);

        // Price range filter test
        $priceResponse = $this->getJson('/api/products?min_price=40&max_price=60');
        $priceResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['name' => 'Wireless Keyboard']);
    }

    public function test_can_fetch_single_product_publicly(): void
    {
        $product = Product::factory()->create([
            'name' => 'Ergonomic Mouse',
            'price' => 45.99,
        ]);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertOk()
            ->assertJson([
                'data' => [
                    'id' => $product->id,
                    'name' => 'Ergonomic Mouse',
                    'price' => 45.99,
                ],
            ]);

        // Also test the /api/public/products/{id} alias
        $aliasResponse = $this->getJson("/api/public/products/{$product->id}");
        $aliasResponse->assertOk()
            ->assertJsonFragment(['name' => 'Ergonomic Mouse']);
    }

    public function test_authenticated_user_can_create_product(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/products', [
            'name' => 'Mechanical Keyboard',
            'description' => 'RGB Gaming Keyboard',
            'price' => 99.99,
            'stock' => 25,
            'category' => 'Electronics',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'product' => ['id', 'name', 'slug', 'price', 'stock', 'category'],
            ])
            ->assertJsonFragment([
                'name' => 'Mechanical Keyboard',
                'price' => 99.99,
                'stock' => 25,
            ]);

        $this->assertDatabaseHas('products', [
            'name' => 'Mechanical Keyboard',
            'user_id' => $user->id,
            'slug' => 'mechanical-keyboard',
        ]);
    }

    public function test_unauthenticated_user_cannot_create_product(): void
    {
        $response = $this->postJson('/api/products', [
            'name' => 'Unauthorized Product',
            'price' => 10.00,
        ]);

        $response->assertUnauthorized();
    }

    public function test_product_creation_validation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/products', [
            'name' => '',
            'price' => -5,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'price']);
    }

    public function test_authenticated_user_can_update_product(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create([
            'user_id' => $user->id,
            'name' => 'Old Product Name',
            'price' => 20.00,
            'stock' => 5,
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/products/{$product->id}", [
            'name' => 'Updated Product Name',
            'price' => 35.50,
            'stock' => 10,
        ]);

        $response->assertOk()
            ->assertJsonFragment([
                'name' => 'Updated Product Name',
                'price' => 35.50,
                'stock' => 10,
            ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Updated Product Name',
            'price' => 35.50,
        ]);
    }

    public function test_user_cannot_update_another_users_product(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $product = Product::factory()->create([
            'user_id' => $owner->id,
            'name' => 'Original Name',
            'price' => 50.00,
        ]);

        $response = $this->actingAs($otherUser, 'sanctum')->putJson("/api/products/{$product->id}", [
            'name' => 'Malicious Update',
            'price' => 1.00,
        ]);

        $response->assertForbidden()
            ->assertJson([
                'message' => 'You are not authorized to update this product.',
            ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Original Name',
            'price' => 50.00,
        ]);
    }

    public function test_unauthenticated_user_cannot_update_product(): void
    {
        $product = Product::factory()->create();

        $response = $this->putJson("/api/products/{$product->id}", [
            'name' => 'Hacked Name',
        ]);

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_delete_product(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->deleteJson("/api/products/{$product->id}");

        $response->assertOk()
            ->assertJson([
                'message' => 'Product deleted successfully',
            ]);

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_user_cannot_delete_another_users_product(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $product = Product::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($otherUser, 'sanctum')->deleteJson("/api/products/{$product->id}");

        $response->assertForbidden()
            ->assertJson([
                'message' => 'You are not authorized to delete this product.',
            ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
        ]);
    }

    public function test_unauthenticated_user_cannot_delete_product(): void
    {
        $product = Product::factory()->create();

        $response = $this->deleteJson("/api/products/{$product->id}");

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_fetch_own_products(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        Product::factory()->count(2)->create(['user_id' => $userA->id]);
        Product::factory()->count(3)->create(['user_id' => $userB->id]);

        $response = $this->actingAs($userA, 'sanctum')->getJson('/api/user/products');

        $response->assertOk()
            ->assertJsonCount(2, 'data');

        // Also test the alias endpoint /api/my-products
        $aliasResponse = $this->actingAs($userA, 'sanctum')->getJson('/api/my-products');
        $aliasResponse->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_unauthenticated_user_cannot_fetch_user_products(): void
    {
        $response = $this->getJson('/api/user/products');

        $response->assertUnauthorized();
    }
}
