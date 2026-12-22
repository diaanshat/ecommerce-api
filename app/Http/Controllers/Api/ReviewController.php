<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Review\StoreReviewRequest;
use App\Http\Requests\Api\Review\UpdateReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    /**
     * GET /products/{product}/reviews  (عام)
     * بيرجّع الريفيوهات + ملخص (المتوسط، العدد، توزيع النجوم).
     */
    public function index(Request $request, Product $product): AnonymousResourceCollection
    {
        $this->ensureProductIsVisible($request, $product);

        $reviews = $product->reviews()
            ->with('user:id,name')
            ->latest()
            ->paginate(15);

        $stats = $product->reviews()
            ->selectRaw('COUNT(*) as total, AVG(rating) as average')
            ->first();

        $distribution = $product->reviews()
            ->selectRaw('rating, COUNT(*) as aggregate')
            ->groupBy('rating')
            ->get()
            ->pluck('aggregate', 'rating');

        return ReviewResource::collection($reviews)->additional([
            'summary' => [
                'reviews_count' => (int) $stats->total,
                'average_rating' => $stats->total > 0 ? round((float) $stats->average, 1) : null,
                'distribution' => collect([5, 4, 3, 2, 1])
                    ->mapWithKeys(fn ($star) => [$star => (int) ($distribution[$star] ?? 0)]),
            ],
        ]);
    }

    /**
     * GET /my/reviews
     */
    public function myReviews(Request $request): AnonymousResourceCollection
    {
        $reviews = $request->user()
            ->reviews()
            ->with('product:id,name,product_slug')
            ->latest()
            ->paginate(15);

        return ReviewResource::collection($reviews);
    }

    /**
     * GET /reviews/{review}  (عام)
     */
    public function show(Review $review): ReviewResource
    {
        return new ReviewResource($review->load(['user:id,name', 'product:id,name,product_slug']));
    }

    /**
     * POST /products/{product}/reviews
     */
    public function store(StoreReviewRequest $request, Product $product): JsonResponse
    {
        Gate::authorize('create', [Review::class, $product]);

        try {
            $review = $product->reviews()->create([
                'user_id' => $request->user()->id,
                ...$request->validated(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // حماية من طلبين متزامنين (unique على user_id + product_id في الداتابيز)
            return response()->json([
                'message' => 'You have already reviewed this product.',
            ], 422);
        }

        return response()->json([
            'message' => 'Review submitted successfully.',
            'data' => new ReviewResource($review->load('user:id,name')),
        ], 201);
    }

    /**
     * PUT|PATCH /reviews/{review}
     */
    public function update(UpdateReviewRequest $request, Review $review): JsonResponse
    {
        Gate::authorize('update', $review);

        $review->update($request->validated());

        return response()->json([
            'message' => 'Review updated successfully.',
            'data' => new ReviewResource($review->load('user:id,name')),
        ]);
    }

    /**
     * DELETE /reviews/{review}
     */
    public function destroy(Review $review): JsonResponse
    {
        Gate::authorize('delete', $review);

        $review->delete();

        return response()->json([
            'message' => 'Review deleted successfully.',
        ]);
    }

    /**
     * المنتج غير الـ active مايظهرش للعامة (نفس منطق ProductController::show).
     */
    private function ensureProductIsVisible(Request $request, Product $product): void
    {
        if ($product->status === 'active') {
            return;
        }

        $user = $request->user('sanctum');
        $isOwnerOrAdmin = $user && ($user->isAdmin() || $product->seller_id === $user->seller?->id);

        if (! $isOwnerOrAdmin) {
            abort(404);
        }
    }
}
