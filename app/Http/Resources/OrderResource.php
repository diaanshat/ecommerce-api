<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isSellerOnly = $user
            && $user->isSeller()
            && ! $user->isAdmin()
            && $this->user_id !== $user->id;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'subtotal' => $this->when(! $isSellerOnly, fn () => (float) $this->subtotal),
            'discount_amount' => $this->when(! $isSellerOnly, fn () => (float) $this->discount_amount),
            'total_amount' => $this->when(! $isSellerOnly, fn () => (float) $this->total_amount),
            'customer' => new UserResource($this->whenLoaded('user')),
            'shipping_address' => new AddressResource($this->whenLoaded('shippingAddress')),
            'coupon' => $this->when(
                ! $isSellerOnly && $this->relationLoaded('coupon'),
                fn () => $this->coupon ? new CouponResource($this->coupon) : null
            ),
            'payment' => $this->when(
                ! $isSellerOnly && $this->relationLoaded('payment'),
                fn () => $this->payment ? new PaymentResource($this->payment) : null
            ),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'sellers_breakdown' => $this->whenLoaded('sellers', function () {
                return $this->sellers->map(fn ($seller) => [
                    'seller_id' => $seller->id,
                    'store_name' => $seller->store_name,
                    'seller_total' => (float) $seller->pivot->total_amount,
                    'seller_status' => $seller->pivot->status,
                ]);
            }),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}