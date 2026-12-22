<?php

namespace App\Policies;

use App\Models\Seller;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class SellerPolicy
{

    public function create(User $user): bool
    {
        return $user->isSeller()
            && $user->seller?->status === 'active';
    }

    public function update(User $user, Seller $seller): bool
    {
        return $seller->user_id === $user->id;
    }

    public function delete(User $user, Seller $seller): bool
    {
        return $user->isAdmin() || $seller->user_id === $user->id;
    }
}
