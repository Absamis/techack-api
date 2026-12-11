<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\VendorStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminVendorIndexRequest;
use App\Http\Requests\Admin\RejectVendorRequest;
use App\Http\Resources\Admin\AdminVendorResource;
use App\Models\Vendor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AdminVendorController extends Controller
{
    /**
     * List all vendor applications and stores with filtering and counts.
     */
    public function index(AdminVendorIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $query = Vendor::query()
            ->with('user')
            ->withCount(['products', 'orderItems']);

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('store_name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('business_email', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search): void {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $sortBy = $validated['sort_by'] ?? 'created_at';
        $sortOrder = $validated['sort_order'] ?? 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $perPage = (int) ($validated['per_page'] ?? 15);

        return AdminVendorResource::collection($query->paginate($perPage));
    }

    /**
     * Show detailed information for a specific vendor.
     */
    public function show(Vendor $vendor): JsonResponse
    {
        $vendor->load('user')->loadCount(['products', 'orderItems']);

        return response()->json([
            'data' => new AdminVendorResource($vendor),
        ], Response::HTTP_OK);
    }

    /**
     * Approve a pending or rejected vendor application.
     */
    public function approve(Vendor $vendor): JsonResponse
    {
        if ($vendor->isApproved()) {
            return response()->json([
                'message' => 'Vendor is already approved.',
                'vendor' => new AdminVendorResource($vendor->load('user')),
            ], Response::HTTP_OK);
        }

        $vendor->update([
            'status' => VendorStatus::Approved,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        return response()->json([
            'message' => 'Vendor approved successfully.',
            'vendor' => new AdminVendorResource($vendor->fresh('user')),
        ], Response::HTTP_OK);
    }

    /**
     * Reject a vendor application and revoke any active tokens.
     */
    public function reject(RejectVendorRequest $request, Vendor $vendor): JsonResponse
    {
        DB::transaction(function () use ($request, $vendor): void {
            $vendor->update([
                'status' => VendorStatus::Rejected,
                'approved_at' => null,
                'rejection_reason' => $request->validated('rejection_reason'),
            ]);

            $vendor->user?->tokens()->delete();
        });

        return response()->json([
            'message' => 'Vendor rejected successfully.',
            'vendor' => new AdminVendorResource($vendor->fresh('user')),
        ], Response::HTTP_OK);
    }

    /**
     * Suspend an active vendor and revoke all active Sanctum tokens.
     */
    public function suspend(Vendor $vendor): JsonResponse
    {
        DB::transaction(function () use ($vendor): void {
            $vendor->update([
                'status' => VendorStatus::Suspended,
            ]);

            $vendor->user?->tokens()->delete();
        });

        return response()->json([
            'message' => 'Vendor suspended successfully.',
            'vendor' => new AdminVendorResource($vendor->fresh('user')),
        ], Response::HTTP_OK);
    }

    /**
     * Reactivate a suspended vendor back to approved status.
     */
    public function unsuspend(Vendor $vendor): JsonResponse
    {
        if (! $vendor->isSuspended()) {
            return response()->json([
                'message' => 'Only suspended vendors can be unsuspended.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $vendor->update([
            'status' => VendorStatus::Approved,
            'approved_at' => $vendor->approved_at ?? now(),
        ]);

        return response()->json([
            'message' => 'Vendor unsuspended successfully.',
            'vendor' => new AdminVendorResource($vendor->fresh('user')),
        ], Response::HTTP_OK);
    }
}
