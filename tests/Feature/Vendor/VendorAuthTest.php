<?php

namespace Tests\Feature\Vendor;

use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VendorAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_can_register_successfully_as_pending(): void
    {
        $response = $this->postJson('/api/vendor/auth/register', [
            'name' => 'Amina Bello',
            'email' => 'amina@acmestore.test',
            'phone' => '+2348012345678',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'store_name' => 'Acme Gadgets',
            'description' => 'Quality electronics and accessories.',
            'city' => 'Lagos',
            'country' => 'Nigeria',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'user' => ['id', 'name', 'email', 'phone', 'role'],
                'vendor' => ['id', 'user_id', 'store_name', 'slug', 'status'],
            ])
            ->assertJsonMissingPath('access_token')
            ->assertJsonFragment([
                'role' => UserRole::Vendor->value,
                'store_name' => 'Acme Gadgets',
                'slug' => 'acme-gadgets',
                'status' => VendorStatus::Pending->value,
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'amina@acmestore.test',
            'role' => UserRole::Vendor->value,
        ]);

        $this->assertDatabaseHas('vendors', [
            'store_name' => 'Acme Gadgets',
            'slug' => 'acme-gadgets',
            'status' => VendorStatus::Pending->value,
        ]);
    }

    public function test_vendor_registration_generates_unique_slug_for_duplicate_store_names(): void
    {
        Vendor::factory()->create([
            'store_name' => 'Acme Gadgets',
            'slug' => 'acme-gadgets',
        ]);

        $response = $this->postJson('/api/vendor/auth/register', [
            'name' => 'Second Owner',
            'email' => 'second@acmestore.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'store_name' => 'Acme Gadgets',
        ]);

        $response->assertCreated()
            ->assertJsonPath('vendor.slug', 'acme-gadgets-1');
    }

    public function test_vendor_registration_validates_required_and_unique_fields(): void
    {
        $existingUser = User::factory()->create(['email' => 'taken@example.com']);
        Vendor::factory()->create([
            'user_id' => $existingUser->id,
            'slug' => 'taken-slug',
        ]);

        $response = $this->postJson('/api/vendor/auth/register', [
            'name' => '',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
            'store_name' => '',
            'slug' => 'taken-slug',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'store_name', 'slug']);
    }

    public function test_approved_vendor_can_login_and_receive_vendor_token(): void
    {
        $user = User::factory()->vendor()->create([
            'email' => 'vendor@example.com',
            'password' => 'Secret123!',
        ]);
        $vendor = Vendor::factory()->create([
            'user_id' => $user->id,
            'status' => VendorStatus::Approved,
        ]);

        $response = $this->postJson('/api/vendor/auth/login', [
            'email' => 'vendor@example.com',
            'password' => 'Secret123!',
            'device_name' => 'Vendor Dashboard Web',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'user' => ['id', 'name', 'email', 'role'],
                'vendor' => ['id', 'store_name', 'slug', 'status'],
                'access_token',
                'token_type',
            ])
            ->assertJsonPath('vendor.id', $vendor->id)
            ->assertJsonPath('token_type', 'Bearer');

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'Vendor Dashboard Web',
        ]);
    }

    public function test_vendor_cannot_login_with_invalid_password(): void
    {
        $user = User::factory()->vendor()->create([
            'email' => 'vendor@example.com',
            'password' => 'Secret123!',
        ]);
        Vendor::factory()->create(['user_id' => $user->id]);

        $response = $this->postJson('/api/vendor/auth/login', [
            'email' => 'vendor@example.com',
            'password' => 'WrongPassword!',
        ]);

        $response->assertUnauthorized()
            ->assertJson(['message' => 'Invalid email or password.']);
    }

    public function test_customer_cannot_login_through_vendor_login(): void
    {
        User::factory()->create([
            'email' => 'customer@example.com',
            'role' => UserRole::Customer,
            'password' => 'Secret123!',
        ]);

        $response = $this->postJson('/api/vendor/auth/login', [
            'email' => 'customer@example.com',
            'password' => 'Secret123!',
        ]);

        $response->assertForbidden()
            ->assertJson(['message' => 'This account is not registered as a vendor.']);
    }

    public function test_pending_suspended_and_rejected_vendors_cannot_login(): void
    {
        $pendingUser = User::factory()->vendor()->create([
            'email' => 'pending@example.com',
            'password' => 'Secret123!',
        ]);
        Vendor::factory()->pending()->create(['user_id' => $pendingUser->id]);

        $this->postJson('/api/vendor/auth/login', [
            'email' => 'pending@example.com',
            'password' => 'Secret123!',
        ])->assertForbidden()
            ->assertJsonPath('status', VendorStatus::Pending->value);

        $suspendedUser = User::factory()->vendor()->create([
            'email' => 'suspended@example.com',
            'password' => 'Secret123!',
        ]);
        Vendor::factory()->suspended()->create(['user_id' => $suspendedUser->id]);

        $this->postJson('/api/vendor/auth/login', [
            'email' => 'suspended@example.com',
            'password' => 'Secret123!',
        ])->assertForbidden()
            ->assertJsonPath('status', VendorStatus::Suspended->value);

        $rejectedUser = User::factory()->vendor()->create([
            'email' => 'rejected@example.com',
            'password' => 'Secret123!',
        ]);
        Vendor::factory()->rejected('Invalid tax ID')->create(['user_id' => $rejectedUser->id]);

        $this->postJson('/api/vendor/auth/login', [
            'email' => 'rejected@example.com',
            'password' => 'Secret123!',
        ])->assertForbidden()
            ->assertJsonPath('status', VendorStatus::Rejected->value)
            ->assertJsonPath('rejection_reason', 'Invalid tax ID');
    }

    public function test_approved_vendor_can_fetch_me_and_non_vendors_or_suspended_are_blocked(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $vendor = Vendor::factory()->create(['user_id' => $vendorUser->id]);

        Sanctum::actingAs($vendorUser, ['vendor']);

        $this->getJson('/api/vendor/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $vendorUser->id)
            ->assertJsonPath('vendor.id', $vendor->id);

        // Customer blocked
        $customer = User::factory()->create(['role' => UserRole::Customer]);
        Sanctum::actingAs($customer, ['vendor']);
        $this->getJson('/api/vendor/auth/me')->assertForbidden();

        // Token lacking vendor ability blocked
        Sanctum::actingAs($vendorUser, ['customer-only']);
        $this->getJson('/api/vendor/auth/me')
            ->assertForbidden()
            ->assertJson(['message' => 'Access denied. Token lacks vendor privileges.']);

        // Suspended vendor with valid token blocked
        $vendor->update(['status' => VendorStatus::Suspended]);
        Sanctum::actingAs($vendorUser->fresh(), ['vendor']);
        $this->getJson('/api/vendor/auth/me')
            ->assertForbidden()
            ->assertJsonPath('status', VendorStatus::Suspended->value);
    }

    public function test_vendor_can_logout_revoking_only_current_token(): void
    {
        $user = User::factory()->vendor()->create();
        Vendor::factory()->create(['user_id' => $user->id]);

        $tokenOne = $user->createToken('device-1', ['vendor'])->plainTextToken;
        $user->createToken('device-2', ['vendor']);

        $this->withHeader('Authorization', 'Bearer '.$tokenOne)
            ->postJson('/api/vendor/auth/logout')
            ->assertOk()
            ->assertJson(['message' => 'Vendor logged out successfully.']);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_approved_vendor_can_change_password_and_other_tokens_are_revoked(): void
    {
        $user = User::factory()->vendor()->create([
            'password' => 'OldPassword123!',
        ]);
        Vendor::factory()->create(['user_id' => $user->id]);

        $currentToken = $user->createToken('current-device', ['vendor'])->plainTextToken;
        $user->createToken('other-device', ['vendor']);

        $this->withHeader('Authorization', 'Bearer '.$currentToken)
            ->postJson('/api/vendor/auth/change-password', [
                'current_password' => 'OldPassword123!',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertOk()
            ->assertJson(['message' => 'Password changed successfully.']);

        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_vendor_change_password_requires_valid_current_password(): void
    {
        $user = User::factory()->vendor()->create([
            'password' => 'OldPassword123!',
        ]);
        Vendor::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user, ['vendor']);

        $this->postJson('/api/vendor/auth/change-password', [
            'current_password' => 'WrongPassword!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);
    }

    public function test_vendor_can_request_and_complete_password_reset(): void
    {
        Notification::fake();

        $user = User::factory()->vendor()->create([
            'email' => 'resetvendor@example.com',
            'password' => 'OldPassword123!',
        ]);
        Vendor::factory()->create(['user_id' => $user->id]);
        $user->createToken('old-session', ['vendor']);

        $this->postJson('/api/vendor/auth/forgot-password', [
            'email' => 'resetvendor@example.com',
        ])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::broker()->createToken($user);

        $this->postJson('/api/vendor/auth/reset-password', [
            'token' => $token,
            'email' => 'resetvendor@example.com',
            'password' => 'ResetPass123!',
            'password_confirmation' => 'ResetPass123!',
        ])->assertOk()
            ->assertJson(['message' => 'Password reset successfully.']);

        $this->assertTrue(Hash::check('ResetPass123!', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_non_vendor_cannot_trigger_or_complete_vendor_password_reset(): void
    {
        Notification::fake();

        $customer = User::factory()->create([
            'email' => 'customer@example.com',
            'role' => UserRole::Customer,
        ]);

        $this->postJson('/api/vendor/auth/forgot-password', [
            'email' => 'customer@example.com',
        ])->assertOk();

        Notification::assertNothingSent();

        $token = Password::broker()->createToken($customer);

        $this->postJson('/api/vendor/auth/reset-password', [
            'token' => $token,
            'email' => 'customer@example.com',
            'password' => 'ResetPass123!',
            'password_confirmation' => 'ResetPass123!',
        ])->assertUnprocessable();
    }
}
