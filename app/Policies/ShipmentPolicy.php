<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;

class ShipmentPolicy
{
    /**
     * يشوف الشحنة: صاحب الأوردر، أو البائع صاحب الشحنة (الأدمن بيعدّي من Gate::before).
     */
    public function view(User $user, Shipment $shipment): bool
    {
        if ($shipment->order?->user_id === $user->id) {
            return true;
        }

        return $user->isSeller() && $shipment->seller_id === $user->seller?->id;
    }

    /**
     * ينشئ شحنة: بائع ليه نصيب في الأوردر ده.
     */
    public function create(User $user, Order $order): bool
    {
        return $user->isSeller()
            && $user->seller
            && $order->orderSellers()->where('seller_id', $user->seller->id)->exists();
    }

    /**
     * يعدّل الشحنة: البائع صاحبها بس.
     */
    public function update(User $user, Shipment $shipment): bool
    {
        return $user->isSeller() && $shipment->seller_id === $user->seller?->id;
    }
}
