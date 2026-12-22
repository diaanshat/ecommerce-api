<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AddressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'country' => $this->country,
            'city' => $this->city,
            'street' => $this->street,
            'phone' => $this->phone,
            'governorate' => $this->governorate,
            'is_default' => (bool) $this->is_default,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}