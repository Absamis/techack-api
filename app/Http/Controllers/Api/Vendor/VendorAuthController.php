<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\VendorChangePasswordRequest;
use App\Http\Requests\Vendor\VendorForgotPasswordRequest;
use App\Http\Requests\Vendor\VendorLoginRequest;
use App\Http\Requests\Vendor\VendorRegisterRequest;
use App\Http\Requests\Vendor\VendorResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Http\Resources\VendorResource;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class VendorAuthController extends Controller
{
    /**
     * Register a new vendor account (pending approval by default).
     */
    public function register(VendorRegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        /** @var array{user: User, vendor: Vendor} $result */
        $result = DB::transaction(function () use ($validated): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'role' => UserRole::Vendor,
                'password' => $validated['password'],
            ]);

            $slug = ! empty($validated['slug'])
                ? $validated['slug']
                : Vendor::generateUniqueSlug($validated['store_name']);

            $vendor = Vendor::create([
                'user_id' => $user->id,
                'store_name' => $validated['store_name'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'business_email' => $validated['business_email'] ?? $validated['email'],
                'business_phone' => $validated['business_phone'] ?? ($validated['phone'] ?? null),
                'address' => $validated['address'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'country' => $validated['country'] ?? null,
                'status' => VendorStatus::Pending,
            ]);

            return [
                'user' => $user,
                'vendor' => $vendor,
            ];
        });

        return response()->json([
            'message' => 'Vendor registration submitted successfully. Your account is pending approval.',
            'user' => new UserResource($result['user']),
            'vendor' => new VendorResource($result['vendor']),
        ], Response::HTTP_CREATED);
    }

    /**
     * Authenticate a vendor and issue a Sanctum bearer token.
     */
    public function login(VendorLoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::with('vendor')
            ->where('email', $validated['email'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $user->isVendor() || $user->vendor === null) {
            return response()->json([
                'message' => 'This account is not registered as a vendor.',
            ], Response::HTTP_FORBIDDEN);
        }

        $vendor = $user->vendor;

        if (! $vendor->isApproved()) {
            return response()->json($vendor->unapprovedPayload(), Response::HTTP_FORBIDDEN);
        }

        $deviceName = $validated['device_name'] ?? 'vendor_auth_token';
        $token = $user->createToken($deviceName, ['vendor'])->plainTextToken;

        return response()->json([
            'message' => 'Vendor logged in successfully.',
            'user' => new UserResource($user),
            'vendor' => new VendorResource($vendor),
            'access_token' => $token,
            'token_type' => 'Bearer',
        ], Response::HTTP_OK);
    }

    /**
     * Get the authenticated vendor's account and store summary.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('vendor');

        return response()->json([
            'user' => new UserResource($user),
            'vendor' => new VendorResource($user->vendor),
        ], Response::HTTP_OK);
    }

    /**
     * Revoke the current Sanctum token for the authenticated vendor.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }

        return response()->json([
            'message' => 'Vendor logged out successfully.',
        ], Response::HTTP_OK);
    }

    /**
     * Change the authenticated vendor's password.
     */
    public function changePassword(VendorChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->update([
            'password' => $validated['password'],
        ]);

        $currentToken = $user->currentAccessToken();
        $user->tokens()
            ->when($currentToken !== null && isset($currentToken->id), fn ($query) => $query->where('id', '!=', $currentToken->id))
            ->delete();

        return response()->json([
            'message' => 'Password changed successfully.',
        ], Response::HTTP_OK);
    }

    /**
     * Send a password reset link to a vendor email address.
     */
    public function forgotPassword(VendorForgotPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $vendorUser = User::query()
            ->where('email', $validated['email'])
            ->where('role', UserRole::Vendor)
            ->whereHas('vendor')
            ->first();

        if ($vendorUser !== null) {
            Password::broker()->sendResetLink(['email' => $vendorUser->email]);
        }

        return response()->json([
            'message' => 'If a vendor account exists for this email, a password reset link has been sent.',
        ], Response::HTTP_OK);
    }

    /**
     * Reset a vendor's password using a valid reset token.
     */
    public function resetPassword(VendorResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $vendorUser = User::query()
            ->where('email', $validated['email'])
            ->where('role', UserRole::Vendor)
            ->whereHas('vendor')
            ->first();

        if ($vendorUser === null) {
            return response()->json([
                'message' => 'Unable to reset password for this vendor account.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $status = Password::broker()->reset(
            [
                'email' => $validated['email'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => __($status),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'message' => 'Password reset successfully.',
        ], Response::HTTP_OK);
    }
}
