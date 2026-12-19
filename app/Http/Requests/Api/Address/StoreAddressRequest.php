<?php

namespace App\Http\Requests\Api\Address;

use Illuminate\Foundation\Http\FormRequest;

class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'country' => ['required', 'string', 'max:100'],
            'governorate' => ['sometimes', 'required', 'string', 'max:40'],
            'city' => ['required', 'string', 'max:100'],
            'street' => ['required', 'string', 'max:50'],
            'address_details'=>[ 'required','string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}