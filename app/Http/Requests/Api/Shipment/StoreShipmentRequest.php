<?php

namespace App\Http\Requests\Api\Shipment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // الصلاحيات في ShipmentPolicy (بتتنادى من الكونترولر)
        return true;
    }

    public function rules(): array
    {
        return [
            'carrier' => ['required', 'string', 'max:50'],
            // رقم التتبع اختياري زي الـ migration، ولو اتبعت لازم يكون مش متكرر لنفس شركة الشحن
            // (لو عايزه إجباري غيّر 'nullable' إلى 'required')
            'tracking_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('shipments', 'tracking_number')
                    ->where('shipping_company', $this->input('shipping_company')),
            ],
        ];
    }
}
