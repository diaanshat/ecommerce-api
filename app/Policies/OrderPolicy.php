<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        if ($order->user_id === $user->id) {
            return true;
        }

        if ($user->isSeller() && $user->seller) {
            return $order->sellers()->where('seller_id', $user->seller->id)->exists();
        }

        return false;
    }

    public function viewPayment(User $user, Order $order): bool
    {
        return $user->isAdmin() || $order->user_id === $user->id;
    }

    public function pay(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function cancel(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function updateSellerStatus(User $user, Order $order): bool
    {
        return $user->isSeller()
            && $user->seller
            && $order->sellers()->where('seller_id', $user->seller->id)->exists();
    }
}