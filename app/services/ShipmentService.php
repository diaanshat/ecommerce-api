<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderSeller;
use App\Models\Seller;
use App\Models\Shipment;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentService
{
    /**
     * الانتقالات المسموحة لحالة الشحنة (State Machine).
     * delivered حالة نهائية، و failed معناها محاولة توصيل فاشلة ويقدر البائع يكمل بعدها.
     */
    private const TRANSITIONS = [
        Shipment::STATUS_SHIPPED => [
            Shipment::STATUS_IN_TRANSIT,
            Shipment::STATUS_OUT_FOR_DELIVERY,
            Shipment::STATUS_DELIVERED,
            Shipment::STATUS_FAILED,
        ],
        Shipment::STATUS_IN_TRANSIT => [
            Shipment::STATUS_OUT_FOR_DELIVERY,
            Shipment::STATUS_DELIVERED,
            Shipment::STATUS_FAILED,
        ],
        Shipment::STATUS_OUT_FOR_DELIVERY => [
            Shipment::STATUS_DELIVERED,
            Shipment::STATUS_FAILED,
        ],
        Shipment::STATUS_FAILED => [
            Shipment::STATUS_IN_TRANSIT,
            Shipment::STATUS_OUT_FOR_DELIVERY,
            Shipment::STATUS_DELIVERED,
        ],
        Shipment::STATUS_DELIVERED => [],
    ];

    /**
     * إنشاء شحنة لنصيب البائع في الأوردر.
     * الشحنة بتبدأ بحالة shipped، ونصيب البائع في order_seller بيتحول من processing إلى shipped.
     */
    public function createShipment(Order $order, Seller $seller, array $data): Shipment
    {
        return DB::transaction(function () use ($order, $seller, $data) {
            // نفس ترتيب القفل المتبع في OrderService و OrderController لمنع الـ Deadlock:
            // الأوردر الأول ← order_seller ← الشحنة
            $lockedOrder = Order::where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedOrder->status, ['cancelled', 'completed'], true)) {
                throw ValidationException::withMessages([
                    'order' => ["Cannot create a shipment for a {$lockedOrder->status} order."],
                ]);
            }

            $orderSeller = OrderSeller::where('order_id', $lockedOrder->id)
                ->where('seller_id', $seller->id)
                ->lockForUpdate()
                ->firstOrFail();

            // لو البائع كان عمل shipped بالـ PATCH قبل كده بنسمحله يضيف بيانات الشحن
            if (! in_array($orderSeller->status, ['processing', 'shipped'], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot create a shipment while your part of the order is '{$orderSeller->status}'. Move it to 'processing' first."],
                ]);
            }

            if (Shipment::where('order_id', $lockedOrder->id)->where('seller_id', $seller->id)->exists()) {
                throw ValidationException::withMessages([
                    'shipment' => ['A shipment already exists for your part of this order.'],
                ]);
            }

            $shipment = Shipment::create([
                'order_id' => $lockedOrder->id,
                'seller_id' => $seller->id,
                'carrier' => $data['carrier'],
                'tracking_number' => $data['tracking_number'] ?? null,
                'status' => Shipment::STATUS_SHIPPED,
                'shipped_at' => now(),
            ]);

            if ($orderSeller->status === 'processing') {
                $orderSeller->update(['status' => 'shipped']);
            }

            $this->syncOrderStatus($lockedOrder);

            return $shipment;
        }, 3);
    }

    /**
     * تحديث بيانات الشحنة أو حالتها.
     * لما الحالة تبقى delivered: نصيب البائع بيتحول delivered، والأوردر بيتقفل completed
     * لو كل البائعين (غير الملغيين) وصّلوا.
     */
    public function updateShipment(Shipment $shipment, array $data): Shipment
    {
        return DB::transaction(function () use ($shipment, $data) {
            $lockedOrder = Order::where('id', $shipment->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $orderSeller = OrderSeller::where('order_id', $lockedOrder->id)
                ->where('seller_id', $shipment->seller_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedShipment = Shipment::where('id', $shipment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedShipment->status === Shipment::STATUS_DELIVERED) {
                throw ValidationException::withMessages([
                    'shipment' => ['A delivered shipment can no longer be updated.'],
                ]);
            }

            if ($orderSeller->status === 'cancelled' || $lockedOrder->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'shipment' => ['Cannot update a shipment of a cancelled order.'],
                ]);
            }

            $payload = Arr::only($data, ['carrier', 'tracking_number']);
            $newStatus = $data['status'] ?? null;

            if ($newStatus !== null && $newStatus !== $lockedShipment->status) {
                $allowed = self::TRANSITIONS[$lockedShipment->status] ?? [];

                if (! in_array($newStatus, $allowed, true)) {
                    throw ValidationException::withMessages([
                        'status' => ["Invalid status transition from '{$lockedShipment->status}' to '{$newStatus}'."],
                    ]);
                }

                $payload['status'] = $newStatus;

                if ($newStatus === Shipment::STATUS_DELIVERED) {
                    $payload['delivered_at'] = now();
                }
            }

            $lockedShipment->update($payload);

            if (($payload['status'] ?? null) === Shipment::STATUS_DELIVERED) {
                if ($orderSeller->status !== 'delivered') {
                    $orderSeller->update(['status' => 'delivered']);
                }

                $this->syncOrderStatus($lockedOrder);
            }

            return $lockedShipment;
        }, 3);
    }

    /**
     * تحديث حالة الأوردر الرئيسي بناءً على حالات البائعين
     * (نفس منطق OrderController::updateSellerStatus بس للحالات اللي بتخص الشحن).
     */
    private function syncOrderStatus(Order $lockedOrder): void
    {
        $activeStatuses = OrderSeller::where('order_id', $lockedOrder->id)
            ->where('status', '!=', 'cancelled')
            ->pluck('status');

        if ($activeStatuses->isNotEmpty() && $activeStatuses->every(fn ($s) => $s === 'delivered')) {
            $lockedOrder->update(['status' => 'completed']);
        } elseif ($lockedOrder->status === 'pending') {
            $lockedOrder->update(['status' => 'processing']);
        }
    }
}
