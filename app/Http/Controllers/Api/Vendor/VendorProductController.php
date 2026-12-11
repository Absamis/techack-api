<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\StoreVendorProductRequest;
use App\Http\Requests\Vendor\ToggleVendorProductStatusRequest;
use App\Http\Requests\Vendor\UpdateVendorProductRequest;
use App\Http\Requests\Vendor\UpdateVendorProductStockRequest;
use App\Http\Requests\Vendor\VendorProductIndexRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class VendorProductController extends Controller
{
    /**
     * Display a paginated, filterable list of the authenticated vendor's products.
     */
    public function index(VendorProductIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $vendor = $request->user()->vendor;
        $lowStockThreshold = (int) ($validated['low_stock_threshold'] ?? 5);

        $query = $vendor->products()->getQuery();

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

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if (! empty($validated['stock_status'])) {
            match ($validated['stock_status']) {
                'in_stock' => $query->where('stock', '>', 0),
                'low_stock' => $query->where('stock', '>', 0)->where('stock', '<=', $lowStockThreshold),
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
     * Store a newly created product for the authenticated vendor.
     */
    public function store(StoreVendorProductRequest $request): JsonResponse
    {
        $user = $request->user();
        $vendor = $user->vendor;
        $validated = $request->validated();

        $validated['user_id'] = $user->id;
        $validated['vendor_id'] = $vendor->id;
        $validated['stock'] = $validated['stock'] ?? 0;
        $validated['is_active'] = $validated['is_active'] ?? true;

        if (empty($validated['slug'])) {
            $validated['slug'] = Product::generateUniqueSlug($validated['name']);
        }

        $product = Product::create($validated);

        return response()->json([
            'message' => 'Product created successfully.',
            'product' => new ProductResource($product),
        ], Response::HTTP_CREATED);
    }

    /**
     * Display a specific product owned by the authenticated vendor.
     */
    public function show(Request $request, Product $product): JsonResponse
    {
        if ($request->user()->cannot('viewForVendor', $product)) {
            return $this->forbiddenResponse('You are not authorized to view this product.');
        }

        return response()->json([
            'data' => new ProductResource($product),
        ], Response::HTTP_OK);
    }

    /**
     * Update a product owned by the authenticated vendor.
     */
    public function update(UpdateVendorProductRequest $request, Product $product): JsonResponse
    {
        if ($request->user()->cannot('update', $product)) {
            return $this->forbiddenResponse('You are not authorized to update this product.');
        }

        $validated = $request->validated();

        if (isset($validated['name']) && empty($validated['slug']) && $validated['name'] !== $product->name) {
            $validated['slug'] = Product::generateUniqueSlug($validated['name'], $product->id);
        }

        $product->update($validated);

        return response()->json([
            'message' => 'Product updated successfully.',
            'product' => new ProductResource($product->fresh()),
        ], Response::HTTP_OK);
    }

    /**
     * Adjust or set the stock quantity for a product owned by the authenticated vendor.
     */
    public function updateStock(UpdateVendorProductStockRequest $request, Product $product): JsonResponse
    {
        if ($request->user()->cannot('update', $product)) {
            return $this->forbiddenResponse('You are not authorized to update stock for this product.');
        }

        $validated = $request->validated();

        if (array_key_exists('stock', $validated) && $validated['stock'] !== null) {
            $newStock = (int) $validated['stock'];
        } else {
            $newStock = $product->stock + (int) $validated['adjustment'];
        }

        if ($newStock < 0) {
            return response()->json([
                'message' => 'Resulting stock cannot be negative.',
                'errors' => [
                    'adjustment' => ['Resulting stock cannot be negative.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $product->update(['stock' => $newStock]);

        return response()->json([
            'message' => 'Product stock updated successfully.',
            'product' => new ProductResource($product->fresh()),
        ], Response::HTTP_OK);
    }

    /**
     * Toggle or explicitly set the active visibility status of a vendor product.
     */
    public function toggleStatus(ToggleVendorProductStatusRequest $request, Product $product): JsonResponse
    {
        if ($request->user()->cannot('update', $product)) {
            return $this->forbiddenResponse('You are not authorized to update status for this product.');
        }

        $validated = $request->validated();
        $isActive = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : ! $product->is_active;

        $product->update(['is_active' => $isActive]);

        return response()->json([
            'message' => 'Product status updated successfully.',
            'product' => new ProductResource($product->fresh()),
        ], Response::HTTP_OK);
    }

    /**
     * Delete a product owned by the authenticated vendor.
     */
    public function destroy(Request $request, Product $product): JsonResponse
    {
        if ($request->user()->cannot('delete', $product)) {
            return $this->forbiddenResponse('You are not authorized to delete this product.');
        }

        $product->delete();

        return response()->json([
            'message' => 'Product deleted successfully.',
        ], Response::HTTP_OK);
    }

    /**
     * Build a consistent 403 forbidden response.
     */
    protected function forbiddenResponse(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
        ], Response::HTTP_FORBIDDEN);
    }
}
