<?php

namespace App\Http\Requests\Api\Shipment;

use App\Models\Shipment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // الصلاحيات في ShipmentPolicy (بتتنادى من الكونترولر)
        return true;
    }

    public function rules(): array
    {
        $shipment = $this->route('shipment');
        $shipping_company = $this->input('carrier', $shipment?->shipping_company);

        return [
            'shipping_company' => ['sometimes', 'required', 'string', 'max:50'],
            'tracking_number' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
                Rule::unique('shipments', 'tracking_number')
                    ->where('shipping_company', $shipping_company)
                    ->ignore($shipment?->id),
            ],
            // صحة الانتقال (مثلاً shipped ← delivered) بتتراجع في ShipmentService
            'status' => ['sometimes', 'required', 'string', Rule::in(Shipment::STATUSES)],
        ];
    }
}
