<?php

namespace App\Http\Requests\Api\Payment;

use Illuminate\Foundation\Http\FormRequest;

class ProcessPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }
    public function rules(): array
    {
        return [
            'transaction_id' => [
                'nullable',
                'string',
                'max:100',
                'unique:payments,transaction_id'
            ],
        ];
    }
}
