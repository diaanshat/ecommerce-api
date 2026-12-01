<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->product_slug,
            'description' => $this->description,
            'price' => (float) $this->price,
            'stock' => $this->stock,
            'image' => $this->image ? asset('storage/' . $this->image) : null,
            'status' => $this->status,
            'reviews_count' => $this->whenCounted('reviews'),
            'average_rating' => $this->whenHas(
                'reviews_avg_rating',
                fn () => $this->reviews_avg_rating ? round((float) $this->reviews_avg_rating, 1) : null
            ),
            'seller' => new SellerResource($this->whenLoaded('seller')),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}