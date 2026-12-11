<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminCustomerIndexRequest;
use App\Http\Resources\Admin\AdminCustomerResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AdminCustomerController extends Controller
{
    /**
     * List all customer accounts with order counts and total spend.
     */
    public function index(AdminCustomerIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $query = User::query()
            ->where('role', UserRole::Customer->value)
            ->withCount('orders')
            ->withSum('orders', 'total');

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $sortBy = $validated['sort_by'] ?? 'created_at';
        $sortOrder = $validated['sort_order'] ?? 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $perPage = (int) ($validated['per_page'] ?? 15);

        return AdminCustomerResource::collection($query->paginate($perPage));
    }

    /**
     * Show detailed information and recent orders for a specific customer.
     */
    public function show(User $customer): JsonResponse
    {
        if ($customer->role !== UserRole::Customer) {
            return response()->json([
                'message' => 'Customer not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        $customer->loadCount('orders')
            ->loadSum('orders', 'total')
            ->load([
                'orders' => fn ($query) => $query
                    ->with('items.vendor:id,store_name,slug')
                    ->orderByRaw('COALESCE(placed_at, created_at) DESC')
                    ->limit(10),
            ]);

        return response()->json([
            'data' => new AdminCustomerResource($customer),
        ], Response::HTTP_OK);
    }

    /**
     * Activate or suspend a customer account, revoking active tokens on suspension.
     */
    public function toggleStatus(Request $request, User $customer): JsonResponse
    {
        if ($customer->role !== UserRole::Customer) {
            return response()->json([
                'message' => 'Customer not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $newStatus = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : ! (bool) $customer->is_active;

        DB::transaction(function () use ($customer, $newStatus): void {
            $customer->update(['is_active' => $newStatus]);

            if (! $newStatus) {
                $customer->tokens()->delete();
            }
        });

        $fresh = $customer->fresh()
            ->loadCount('orders')
            ->loadSum('orders', 'total');

        return response()->json([
            'message' => $newStatus ? 'Customer account activated.' : 'Customer account suspended.',
            'customer' => new AdminCustomerResource($fresh),
        ], Response::HTTP_OK);
    }
}
