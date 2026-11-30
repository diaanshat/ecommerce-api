<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function create(User $user): bool
    {
        return $user->isSeller() && $user->seller()->exists();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->isSeller() && $product->seller_id === $user->seller?->id;
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->isSeller() && $product->seller_id === $user->seller?->id;
    }
}