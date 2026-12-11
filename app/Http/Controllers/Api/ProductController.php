<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ProductController extends Controller
{
    /**
     * Display a listing of products (public).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Product::query()->with('vendor:id,store_name,slug');

        // If unauthenticated or unless specified, only return active products
        if (! $request->user() || ! $request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }

        // Filter by in-stock availability
        if ($request->boolean('in_stock')) {
            $query->where('stock', '>', 0);
        }

        // Filter by vendor store slug
        if ($vendorSlug = $request->input('vendor_slug')) {
            $query->whereHas('vendor', fn ($q) => $q->where('slug', $vendorSlug));
        }

        // Search by name or description
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Filter by category
        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }

        // Filter by price range
        if ($minPrice = $request->input('min_price')) {
            $query->where('price', '>=', (float) $minPrice);
        }
        if ($maxPrice = $request->input('max_price')) {
            $query->where('price', '<=', (float) $maxPrice);
        }

        // Sorting
        $sortBy = $request->input('sort_by', 'created_at');
        $sortOrder = strtolower($request->input('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['name', 'price', 'created_at', 'stock'];
        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy, $sortOrder);
        } else {
            $query->latest();
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return ProductResource::collection($query->paginate($perPage));
    }

    /**
     * Display the specified product (public).
     */
    public function show(Request $request, Product $product): ProductResource|JsonResponse
    {
        $user = $request->user('sanctum');

        if (! $product->is_active && (! $user || $user->cannot('update', $product))) {
            return response()->json([
                'message' => 'Product not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        return new ProductResource($product->load('vendor:id,store_name,slug'));
    }

    /**
     * Display a listing of products owned by the authenticated user (auth:sanctum).
     */
    public function userProducts(Request $request): AnonymousResourceCollection
    {
        $query = $request->user()->products();

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }

        if ($minPrice = $request->input('min_price')) {
            $query->where('price', '>=', (float) $minPrice);
        }
        if ($maxPrice = $request->input('max_price')) {
            $query->where('price', '<=', (float) $maxPrice);
        }

        $sortBy = $request->input('sort_by', 'created_at');
        $sortOrder = strtolower($request->input('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['name', 'price', 'created_at', 'stock'];
        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy, $sortOrder);
        } else {
            $query->latest();
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return ProductResource::collection($query->paginate($perPage));
    }

    /**
     * Store a newly created product (auth:sanctum).
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $validated['user_id'] = $user->id;

        if ($user->isApprovedVendor()) {
            $validated['vendor_id'] = $user->vendor->id;
        }

        if (empty($validated['slug'])) {
            $validated['slug'] = Product::generateUniqueSlug($validated['name']);
        }

        $product = Product::create($validated);

        return response()->json([
            'message' => 'Product created successfully',
            'product' => new ProductResource($product),
        ], Response::HTTP_CREATED);
    }

    /**
     * Update the specified product (auth:sanctum).
     */
    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        if ($request->user()->cannot('update', $product)) {
            return response()->json([
                'message' => 'You are not authorized to update this product.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validated();

        if (isset($validated['name']) && empty($validated['slug']) && $validated['name'] !== $product->name) {
            $validated['slug'] = Product::generateUniqueSlug($validated['name'], $product->id);
        }

        $product->update($validated);

        return response()->json([
            'message' => 'Product updated successfully',
            'product' => new ProductResource($product->fresh()),
        ], Response::HTTP_OK);
    }

    /**
     * Remove the specified product (auth:sanctum).
     */
    public function destroy(Request $request, Product $product): JsonResponse
    {
        if ($request->user()->cannot('delete', $product)) {
            return response()->json([
                'message' => 'You are not authorized to delete this product.',
            ], Response::HTTP_FORBIDDEN);
        }

        $product->delete();

        return response()->json([
            'message' => 'Product deleted successfully',
        ], Response::HTTP_OK);
    }
}
