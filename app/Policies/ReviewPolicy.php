<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReviewPolicy
{
    /**
     * أي يوزر مسجّل يقدر يكتب ريفيو (شرط الشراء والتكرار في StoreReviewRequest)،
     * ماعدا البائع على منتجه هو.
     */
    public function create(User $user, Product $product): Response|bool
    {
        if ($product->seller?->user_id === $user->id) {
            return Response::deny('You cannot review your own product.');
        }

        return true;
    }

    /**
     * صاحب الريفيو بس يعدّل (الأدمن بيعدّي من Gate::before).
     */
    public function update(User $user, Review $review): bool
    {
        return $review->user_id === $user->id;
    }

    /**
     * صاحب الريفيو أو الأدمن يمسح. البائع مينفعش يمسح ريفيوهات منتجاته.
     */
    public function delete(User $user, Review $review): bool
    {
        return $review->user_id === $user->id;
    }
}
