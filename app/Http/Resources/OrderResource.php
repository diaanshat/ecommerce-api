<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'subtotal' => isset($this->subtotal) ? (float) $this->subtotal : null,
            'discount_amount' => isset($this->discount_amount) ? (float) $this->discount_amount : 0.0,
            'total_amount' => (float) $this->total_amount,
            'customer' => new UserResource($this->whenLoaded('user')),
            'shipping_address' => new AddressResource($this->whenLoaded('shippingAddress')),
            'coupon' => new CouponResource($this->whenLoaded('coupon')),
            'payment' => new PaymentResource($this->whenLoaded('payment')),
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