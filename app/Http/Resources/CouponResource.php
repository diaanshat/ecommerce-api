<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CouponResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'scope' => $this->seller_id ? 'seller' : 'platform',
            'seller_id' => $this->seller_id,
            'seller' => new SellerResource($this->whenLoaded('seller')),
            'discount_type' => $this->discount_type,
            'discount_value' => (float) $this->discount_value,
            'usage_limit' => $this->usage_limit,
            'used_count' => $this->used_count,
            'is_valid' => $this->isValid(),
            'expires_at' => $this->expires_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}