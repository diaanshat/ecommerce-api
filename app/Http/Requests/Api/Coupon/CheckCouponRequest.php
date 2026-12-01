<?php

namespace App\Http\Requests\Api\Coupon;

use Illuminate\Foundation\Http\FormRequest;

class CheckCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
            'total' => ['required', 'numeric', 'min:0.01'],
            'seller_id' => ['nullable', 'integer', 'exists:sellers,id'],
        ];
    }
}