<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Coupon\CheckCouponRequest;
use App\Http\Requests\Api\Coupon\StoreCouponRequest;
use App\Http\Requests\Api\Coupon\UpdateCouponRequest;
use App\Http\Resources\CouponResource;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CouponController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Coupon::class);

        $user = $request->user();

        if ($user->isAdmin()) {
            $query = Coupon::with('seller');
        } else {
            $seller = $user->seller;
            if (! $seller) {
                abort(403, 'Seller profile not found.');
            }

            $query = $seller->coupons();
        }

        return CouponResource::collection($query->latest()->paginate(15));
    }

    public function store(StoreCouponRequest $request): JsonResponse
    {
        Gate::authorize('create', Coupon::class);

        $data = $request->validated();
        $user = $request->user();

        if ($user->isSeller()) {
            $seller = $user->seller;
            if (! $seller) {
                abort(403, 'Seller profile not found.');
            }

            $data['seller_id'] = $seller->id;
        } else {
            $data['seller_id'] = null;
        }

        $coupon = Coupon::create($data);

        return response()->json([
            'message' => 'Coupon created successfully.',
            'data' => new CouponResource($coupon),
        ], 201);
    }

    public function show(Coupon $coupon): CouponResource
    {
        Gate::authorize('view', $coupon);

        $coupon->load('seller');

        return new CouponResource($coupon);
    }


    public function update(UpdateCouponRequest $request, Coupon $coupon): JsonResponse
    {
        Gate::authorize('update', $coupon);

        $coupon->update($request->validated());

        return response()->json([
            'message' => 'Coupon updated successfully.',
            'data' => new CouponResource($coupon),
        ]);
    }

    public function destroy(Coupon $coupon): JsonResponse
    {
        Gate::authorize('delete', $coupon);

        $coupon->delete();

        return response()->json([
            'message' => 'Coupon deleted successfully.',
        ]);
    }

    public function check(CheckCouponRequest $request): JsonResponse
    {
        $code = strtoupper(trim($request->input('code')));
        $coupon = Coupon::where('code', $code)->first();

        if (! $coupon || ! $coupon->isValid()) {
            return response()->json([
                'message' => 'Invalid or expired coupon code.',
            ], 422);
        }

        if ($coupon->seller_id !== null) {
            if (! $request->filled('seller_id') || $request->integer('seller_id') !== $coupon->seller_id) {
                return response()->json([
                    'message' => 'This coupon is only valid for a specific store.',
                ], 422);
            }
        }

        $total = (float) $request->input('total');
        $discount = $coupon->calculateDiscount($total);

        return response()->json([
            'message' => 'Coupon applied successfully.',
            'data' => [
                'code' => $coupon->code,
                'scope' => $coupon->seller_id ? 'seller' : 'platform',
                'seller_id' => $coupon->seller_id,
                'discount_type' => $coupon->discount_type,
                'discount_value' => (float) $coupon->discount_value,
                'original_total' => round($total, 2),
                'discount_amount' => round($discount, 2),
                'final_total' => round(max(0, $total - $discount), 2),
            ],
        ]);
    }
}
