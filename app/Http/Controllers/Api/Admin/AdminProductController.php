<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminProductIndexRequest;
use App\Http\Requests\Admin\AdminUpdateProductRequest;
use App\Http\Requests\Vendor\ToggleVendorProductStatusRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class AdminProductController extends Controller
{
    /**
     * List all products across all vendors with filtering and sorting.
     */
    public function index(AdminProductIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $query = Product::query()->with('vendor:id,store_name,slug');

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if (! empty($validated['category'])) {
            $query->where('category', $validated['category']);
        }

        if (! empty($validated['vendor_id'])) {
            $query->where('vendor_id', (int) $validated['vendor_id']);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if (! empty($validated['stock_status'])) {
            match ($validated['stock_status']) {
                'in_stock' => $query->where('stock', '>', 0),
                'low_stock' => $query->where('stock', '>', 0)->where('stock', '<=', 5),
                'out_of_stock' => $query->where('stock', '<=', 0),
                default => null,
            };
        }

        if (isset($validated['min_price'])) {
            $query->where('price', '>=', (float) $validated['min_price']);
        }

        if (isset($validated['max_price'])) {
            $query->where('price', '<=', (float) $validated['max_price']);
        }

        $sortBy = $validated['sort_by'] ?? 'created_at';
        $sortOrder = $validated['sort_order'] ?? 'desc';
        $query->orderBy($sortBy, $sortOrder);

        $perPage = (int) ($validated['per_page'] ?? 15);

        return ProductResource::collection($query->paginate($perPage));
    }

    /**
     * Show detailed information for any product.
     */
    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'data' => new ProductResource($product->load('vendor:id,store_name,slug')),
        ], Response::HTTP_OK);
    }

    /**
     * Moderate or update a product.
     */
    public function update(AdminUpdateProductRequest $request, Product $product): JsonResponse
    {
        $validated = $request->validated();

        if (isset($validated['name']) && empty($validated['slug']) && $validated['name'] !== $product->name) {
            $validated['slug'] = Product::generateUniqueSlug($validated['name'], $product->id);
        }

        $product->update($validated);

        return response()->json([
            'message' => 'Product updated successfully.',
            'product' => new ProductResource($product->fresh('vendor:id,store_name,slug')),
        ], Response::HTTP_OK);
    }

    /**
     * Toggle or explicitly set the active visibility status of a product.
     */
    public function toggleStatus(ToggleVendorProductStatusRequest $request, Product $product): JsonResponse
    {
        $validated = $request->validated();
        $isActive = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : ! $product->is_active;

        $product->update(['is_active' => $isActive]);

        return response()->json([
            'message' => 'Product status updated successfully.',
            'product' => new ProductResource($product->fresh('vendor:id,store_name,slug')),
        ], Response::HTTP_OK);
    }

    /**
     * Permanently delete a product.
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json([
            'message' => 'Product deleted successfully.',
        ], Response::HTTP_OK);
    }
}
