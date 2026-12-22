<?php

namespace App\Http\Requests\Api\Review;

use App\Models\OrderItem;
use App\Models\Review;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        // الصلاحيات في ReviewPolicy (بتتنادى من الكونترولر)
        return true;
    }

    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * قواعد الشغل: تقييم واحد لكل منتج، ولازم المنتج يكون وصل للعميل فعلاً (Verified Purchase).
     * وضعناها هنا (مش في الـ Policy) عشان Gate::before بتاع الأدمن ميتخطاهاش.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $user = $this->user();
            $product = $this->route('product');

            $alreadyReviewed = Review::where('user_id', $user->id)
                ->where('product_id', $product->id)
                ->exists();

            if ($alreadyReviewed) {
                $validator->errors()->add('product', 'You have already reviewed this product.');

                return;
            }

            // أوردر العميل فيه المنتج ده، ونصيب بائع المنتج في الأوردر حالته delivered
            $hasReceivedProduct = OrderItem::where('product_id', $product->id)
                ->whereHas('order', fn ($orderQuery) => $orderQuery
                    ->where('user_id', $user->id)
                    ->whereHas('orderSellers', fn ($sellerQuery) => $sellerQuery
                        ->where('seller_id', $product->seller_id)
                        ->where('status', 'delivered')))
                ->exists();

            if (! $hasReceivedProduct) {
                $validator->errors()->add('product', 'You can only review products that have been delivered to you.');
            }
        });
    }
}
