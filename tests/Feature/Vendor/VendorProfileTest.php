<?php

namespace Tests\Feature\Vendor;

use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VendorProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_and_non_approved_vendors_cannot_access_profile(): void
    {
        $this->getJson('/api/vendor/profile')->assertUnauthorized();

        $customer = User::factory()->create(['role' => UserRole::Customer]);
        Sanctum::actingAs($customer, ['vendor']);
        $this->getJson('/api/vendor/profile')->assertForbidden();

        $pendingUser = User::factory()->vendor()->create();
        Vendor::factory()->pending()->create(['user_id' => $pendingUser->id]);
        Sanctum::actingAs($pendingUser, ['vendor']);
        $this->getJson('/api/vendor/profile')->assertForbidden();
    }

    public function test_approved_vendor_can_view_and_update_owner_and_store_profile(): void
    {
        $user = User::factory()->vendor()->create([
            'name' => 'Old Owner',
            'email' => 'old@store.test',
            'email_verified_at' => now(),
        ]);
        $vendor = Vendor::factory()->create([
            'user_id' => $user->id,
            'store_name' => 'Old Store',
            'slug' => 'old-store',
            'status' => VendorStatus::Approved,
        ]);

        Sanctum::actingAs($user, ['vendor']);

        $this->getJson('/api/vendor/profile')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('vendor.id', $vendor->id)
            ->assertJsonPath('payout.is_configured', false);

        $response = $this->patchJson('/api/vendor/profile', [
            'name' => 'New Owner',
            'email' => 'new@store.test',
            'phone' => '+2348099999999',
            'store_name' => 'HackIt Electronics',
            'slug' => 'hackit-electronics',
            'description' => 'Curated gadgets and accessories.',
            'business_email' => 'support@hackitelectronics.test',
            'city' => 'Abuja',
            'country' => 'Nigeria',
            'status' => VendorStatus::Suspended->value, // must be ignored
        ]);

        $response->assertOk()
            ->assertJsonPath('user.name', 'New Owner')
            ->assertJsonPath('user.email', 'new@store.test')
            ->assertJsonPath('vendor.store_name', 'HackIt Electronics')
            ->assertJsonPath('vendor.slug', 'hackit-electronics')
            ->assertJsonPath('vendor.city', 'Abuja')
            ->assertJsonPath('vendor.status', VendorStatus::Approved->value);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_vendor_profile_update_validates_unique_email_and_slug(): void
    {
        $otherUser = User::factory()->vendor()->create(['email' => 'taken@example.com']);
        Vendor::factory()->create([
            'user_id' => $otherUser->id,
            'slug' => 'taken-store',
        ]);

        $user = User::factory()->vendor()->create();
        Vendor::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user, ['vendor']);

        $this->patchJson('/api/vendor/profile', [
            'email' => 'taken@example.com',
            'slug' => 'taken-store',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'slug']);
    }

    public function test_vendor_can_upload_branding_media_files(): void
    {
        Storage::fake('public');

        $user = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user, ['vendor']);

        $logo = UploadedFile::fake()->image('logo.png', 200, 200);
        $banner = UploadedFile::fake()->image('banner.jpg', 1200, 400);

        $response = $this->post('/api/vendor/profile/media', [
            'logo' => $logo,
            'banner' => $banner,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('vendor.id', $vendor->id);

        $freshVendor = $vendor->fresh();
        $this->assertNotNull($freshVendor->logo_url);
        $this->assertNotNull($freshVendor->banner_url);
        Storage::disk('public')->assertExists("vendors/{$vendor->id}/branding/{$logo->hashName()}");
        Storage::disk('public')->assertExists("vendors/{$vendor->id}/branding/{$banner->hashName()}");
    }

    public function test_vendor_can_manage_encrypted_payout_details_with_password_confirmation(): void
    {
        $user = User::factory()->vendor()->create([
            'password' => 'VendorSecret123!',
        ]);
        $vendor = Vendor::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user, ['vendor']);

        // Reject wrong current_password
        $this->putJson('/api/vendor/profile/payout', [
            'current_password' => 'WrongPass!',
            'payout_method' => 'bank_transfer',
            'bank_name' => 'Access Bank',
            'account_name' => 'HackIt Gadgets Ltd',
            'account_number' => '0123456789',
            'currency' => 'ngn',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        // Accept valid current_password and mask account number in response
        $this->putJson('/api/vendor/profile/payout', [
            'current_password' => 'VendorSecret123!',
            'payout_method' => 'bank_transfer',
            'bank_name' => 'Access Bank',
            'bank_code' => '044',
            'account_name' => 'HackIt Gadgets Ltd',
            'account_number' => '0123456789',
            'currency' => 'ngn',
        ])->assertOk()
            ->assertJsonPath('payout.is_configured', true)
            ->assertJsonPath('payout.bank_name', 'Access Bank')
            ->assertJsonPath('payout.currency', 'NGN')
            ->assertJsonPath('payout.account_number_masked', '******6789')
            ->assertJsonMissing(['account_number' => '0123456789']);

        // Verify showPayout returns masked summary too
        $this->getJson('/api/vendor/profile/payout')
            ->assertOk()
            ->assertJsonPath('payout.account_number_masked', '******6789')
            ->assertJsonMissing(['account_number' => '0123456789']);

        // Verify decrypted model attribute still stores full value
        $this->assertSame('0123456789', $vendor->fresh()->payout_details['account_number']);
    }
}
