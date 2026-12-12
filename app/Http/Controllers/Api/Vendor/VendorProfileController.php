<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\UpdateVendorPayoutRequest;
use App\Http\Requests\Vendor\UpdateVendorProfileMediaRequest;
use App\Http\Requests\Vendor\UpdateVendorProfileRequest;
use App\Http\Resources\UserResource;
use App\Http\Resources\Vendor\VendorPayoutResource;
use App\Http\Resources\VendorResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class VendorProfileController extends Controller
{
    /**
     * Retrieve the authenticated vendor's user account, store profile, and masked payout summary.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load('vendor');
        $vendor = $user->vendor;

        return response()->json([
            'user' => new UserResource($user),
            'vendor' => new VendorResource($vendor),
            'payout' => new VendorPayoutResource($vendor),
        ], Response::HTTP_OK);
    }

    /**
     * Update the authenticated vendor's owner account and store profile details.
     */
    public function update(UpdateVendorProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $vendor = $user->vendor;
        $validated = $request->validated();

        $userFields = Arr::only($validated, ['name', 'email', 'phone']);
        $vendorFields = Arr::only($validated, [
            'store_name',
            'slug',
            'description',
            'business_email',
            'business_phone',
            'address',
            'city',
            'state',
            'country',
            'peearns_location_id',
            'peearns_location_name',
            'logo_url',
            'banner_url',
        ]);

        DB::transaction(function () use ($user, $vendor, $userFields, $vendorFields): void {
            if ($userFields !== []) {
                if (isset($userFields['email']) && $userFields['email'] !== $user->email) {
                    $user->email_verified_at = null;
                }

                $user->fill($userFields)->save();
            }

            if ($vendorFields !== []) {
                $vendor->update($vendorFields);
            }
        });

        $freshUser = $user->fresh('vendor');

        return response()->json([
            'message' => 'Vendor profile updated successfully.',
            'user' => new UserResource($freshUser),
            'vendor' => new VendorResource($freshUser->vendor),
        ], Response::HTTP_OK);
    }

    /**
     * Upload store branding images (logo and/or banner) to public storage.
     */
    public function updateMedia(UpdateVendorProfileMediaRequest $request): JsonResponse
    {
        $vendor = $request->user()->vendor;
        $updates = [];

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store("vendors/{$vendor->id}/branding", 'public');
            $updates['logo_url'] = Storage::disk('public')->url($path);
        }

        if ($request->hasFile('banner')) {
            $path = $request->file('banner')->store("vendors/{$vendor->id}/branding", 'public');
            $updates['banner_url'] = Storage::disk('public')->url($path);
        }

        if ($updates !== []) {
            $vendor->update($updates);
        }

        return response()->json([
            'message' => 'Vendor branding updated successfully.',
            'vendor' => new VendorResource($vendor->fresh()),
        ], Response::HTTP_OK);
    }

    /**
     * Retrieve the authenticated vendor's masked payout settings.
     */
    public function showPayout(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendor;

        return response()->json([
            'payout' => new VendorPayoutResource($vendor),
        ], Response::HTTP_OK);
    }

    /**
     * Update the authenticated vendor's encrypted payout settings after password confirmation.
     */
    public function updatePayout(UpdateVendorPayoutRequest $request): JsonResponse
    {
        $vendor = $request->user()->vendor;
        $validated = $request->validated();

        $vendor->update([
            'payout_details' => [
                'payout_method' => $validated['payout_method'],
                'bank_name' => $validated['bank_name'] ?? null,
                'bank_code' => $validated['bank_code'] ?? null,
                'provider' => $validated['provider'] ?? null,
                'account_name' => $validated['account_name'],
                'account_number' => $validated['account_number'],
                'currency' => $validated['currency'],
                'updated_at' => now()->toISOString(),
            ],
        ]);

        return response()->json([
            'message' => 'Vendor payout settings updated successfully.',
            'payout' => new VendorPayoutResource($vendor->fresh()),
        ], Response::HTTP_OK);
    }
}
