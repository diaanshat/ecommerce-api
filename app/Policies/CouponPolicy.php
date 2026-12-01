<?php

namespace App\Policies;

use App\Models\Coupon;
use App\Models\User;

class CouponPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSeller() && $user->seller()->exists();
    }

    public function view(User $user, Coupon $coupon): bool
    {
        return $user->isSeller() && $coupon->seller_id === $user->seller?->id;
    }

    public function create(User $user): bool
    {
        return $user->isSeller() && $user->seller()->exists();
    }

    public function update(User $user, Coupon $coupon): bool
    {
        return $user->isSeller() && $coupon->seller_id === $user->seller?->id;
    }

    public function delete(User $user, Coupon $coupon): bool
    {
        return $user->isSeller() && $coupon->seller_id === $user->seller?->id;
    }
}