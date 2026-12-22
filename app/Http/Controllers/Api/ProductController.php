<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Product\StoreProductRequest;
use App\Http\Requests\Api\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->where('status', 'active')
            ->with(['seller', 'category'])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->input('search');
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('category_id'), fn($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('seller_id'), fn($q) => $q->where('seller_id', $request->integer('seller_id')))
            ->when($request->filled('min_price'), fn($q) => $q->where('price', '>=', $request->float('min_price')))
            ->when($request->filled('max_price'), fn($q) => $q->where('price', '<=', $request->float('max_price')))
            ->when($request->input('sort'), function ($query, $sort) {
                match ($sort) {
                    'price_asc' => $query->orderBy('price', 'asc'),
                    'price_desc' => $query->orderBy('price', 'desc'),
                    default => $query->latest(),
                };
            }, fn($query) => $query->latest())
            ->paginate(15);

        return ProductResource::collection($products);
    }

    public function myProducts(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('access-seller');

        $seller = $request->user()->seller;

        if (! $seller) {
            abort(403, 'You must create a seller profile first.');
        }

        $products = $seller->products()
            ->with('category')
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->latest()
            ->paginate(15);

        return ProductResource::collection($products);
    }

    public function show(Request $request, Product $product): ProductResource
    {
        $user = $request->user('sanctum');
        $isOwnerOrAdmin = $user && ($user->isAdmin() || $product->seller_id === $user->seller?->id);

        if ($product->status !== 'active' && ! $isOwnerOrAdmin) {
            abort(404);
        }

        $product->load(['seller', 'category'])
            ->loadCount('reviews')
            ->loadAvg('reviews', 'rating');

        return new ProductResource($product);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        Gate::authorize('create', Product::class);

        $seller = $request->user()->seller;
        if (! $seller) {
            abort(403, 'You must have a seller profile to create products.');
        }

        $data = $request->validated();

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('products', 'public');
        }

        $product = $seller->products()->create($data);
        $product->load(['seller', 'category']);

        return response()->json([
            'message' => 'Product created successfully.',
            'data' => new ProductResource($product),
        ], 201);
    }
    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        Gate::authorize('update', $product);

        $data = $request->validated();

        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $data['image'] = $request->file('image')->store('products', 'public');
        }

        $product->update($data);
        $product->load(['seller', 'category']);

        return response()->json([
            'message' => 'Product updated successfully.',
            'data' => new ProductResource($product),
        ]);
    }

    public function destroy(Product $product): JsonResponse
    {
        Gate::authorize('delete', $product);

        if ($product->orderItems()->exists()) {
            return response()->json([
                'message' => 'Cannot delete a product linked to existing orders. Set status to inactive instead.',
            ], 422);
        }

        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete();

        return response()->json([
            'message' => 'Product deleted successfully.',
        ]);
    }
}
