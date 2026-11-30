<?php
namespace App\Http\Requests\Api\Seller;
use Illuminate\Foundation\Http\FormRequest;
class StoreSellerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
    return [
        'store_name' => ['required', 'string', 'max:150', 'unique:sellers,store_name'],
        'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'], // أقصى حجم 2 ميجا
        'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}