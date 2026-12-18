<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    /**
     * تنفيذ عملية الشراء وتقسيم الطلب على البائعين داخل Transaction آمنة.
     */
    public function placeOrder(User $user, array $data, ?string $idempotencyKey = null): Order
    {
        if ($idempotencyKey) {
            $cacheKey = "checkout_idempotency:{$user->id}:{$idempotencyKey}";
            $existingOrderId = Cache::get($cacheKey);

            if ($existingOrderId) {
                $existingOrder = Order::with(['items.product', 'sellers', 'shippingAddress', 'coupon', 'payment'])
                    ->find($existingOrderId);

                if ($existingOrder) {
                    return $existingOrder;
                }
            }
        }

        $lock = Cache::lock("checkout_lock:{$user->id}", 10);

        return $lock->block(5, function () use ($user, $data, $idempotencyKey) {
            if ($idempotencyKey) {
                $cacheKey = "checkout_idempotency:{$user->id}:{$idempotencyKey}";
                $existingOrderId = Cache::get($cacheKey);

                if ($existingOrderId && ($existingOrder = Order::find($existingOrderId))) {
                    return $existingOrder->load(['items.product', 'sellers', 'shippingAddress', 'coupon', 'payment']);
                }
            }

            $order = DB::transaction(function () use ($user, $data) {
                // 1. تجميع الكميات في حال تكرار نفس المنتج
                $groupedItems = [];
                foreach ($data['items'] as $item) {
                    $productId = (int) $item['product_id'];
                    $groupedItems[$productId] = ($groupedItems[$productId] ?? 0) + (int) $item['quantity'];
                }

                // 2. قفل صفوف المنتجات في قاعدة البيانات لمنع سحب نفس المخزون في نفس اللحظة
                $products = Product::with('seller')
                    ->whereIn('id', array_keys($groupedItems))
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $orderItemsPayload = [];
                $sellerTotals = [];
                $orderSubtotal = 0.0;

                foreach ($groupedItems as $productId => $quantity) {
                    $product = $products->get($productId);

                    if (! $product || $product->status !== 'active') {
                        throw ValidationException::withMessages([
                            'items' => ["Product ID {$productId} is unavailable."],
                        ]);
                    }

                    if ($product->seller?->user_id === $user->id) {
                        throw ValidationException::withMessages([
                            'items' => ["You cannot purchase your own product: {$product->name}."],
                        ]);
                    }

                    if ($product->stock < $quantity) {
                        throw ValidationException::withMessages([
                            'items' => ["Insufficient stock for '{$product->name}'. Available: {$product->stock}."],
                        ]);
                    }

                    $lineSubtotal = round((float) $product->price * $quantity, 2);
                    $orderSubtotal = round($orderSubtotal + $lineSubtotal, 2);

                    $sellerId = $product->seller_id;
                    $sellerTotals[$sellerId] = round(($sellerTotals[$sellerId] ?? 0.0) + $lineSubtotal, 2);

                    $orderItemsPayload[] = [
                        'product' => $product,
                        'quantity' => $quantity,
                        'price' => $product->price,
                        'subtotal' => $lineSubtotal,
                    ];
                }

                // 3. التحقق من الكوبون وتطبيق الخصم (كوبون منصة أو كوبون بائع محدد)
                $coupon = null;
                $discountAmount = 0.0;

                if (! empty($data['coupon_code'])) {
                    $code = strtoupper(trim($data['coupon_code']));
                    $coupon = Coupon::where('code', $code)->lockForUpdate()->first();

                    if (! $coupon || ! $coupon->isValid()) {
                        throw ValidationException::withMessages([
                            'coupon_code' => ['Invalid or expired coupon code.'],
                        ]);
                    }

                    if ($coupon->seller_id !== null) {
                        // كوبون خاص ببائع معين: يُخصم من نصيب هذا البائع فقط
                        if (! isset($sellerTotals[$coupon->seller_id])) {
                            throw ValidationException::withMessages([
                                'coupon_code' => ['This coupon does not apply to any products in your cart.'],
                            ]);
                        }

                        $discountAmount = round($coupon->calculateDiscount($sellerTotals[$coupon->seller_id]), 2);
                        $sellerTotals[$coupon->seller_id] = round(max(0, $sellerTotals[$coupon->seller_id] - $discountAmount), 2);
                    } else {
                        // كوبون عام للمنصة (Admin): يُخصم من إجمالي الفاتورة
                        $discountAmount = round($coupon->calculateDiscount($orderSubtotal), 2);
                    }

                    $coupon->increment('used_count');
                }

                $finalTotal = round(max(0, $orderSubtotal - $discountAmount), 2);

                // 4. إنشاء الطلب الرئيسي
                $order = Order::create([
                    'user_id' => $user->id,
                    'shipping_address_id' => $data['shipping_address_id'],
                    'coupon_id' => $coupon?->id,
                    'subtotal' => $orderSubtotal,
                    'discount_amount' => $discountAmount,
                    'total_amount' => $finalTotal,
                    'status' => 'pending',
                ]);

                // 5. إنشاء عناصر الطلب وخصم المخزون
                foreach ($orderItemsPayload as $itemPayload) {
                    $order->items()->create([
                        'product_id' => $itemPayload['product']->id,
                        'price' => $itemPayload['price'],
                        'quantity' => $itemPayload['quantity'],
                        'subtotal' => $itemPayload['subtotal'],
                    ]);

                    $itemPayload['product']->decrement('stock', $itemPayload['quantity']);
                }

                // 6. تقسيم الطلب على البائعين في الجدول الوسيط order_seller
                $pivotData = [];
                foreach ($sellerTotals as $sellerId => $sellerAmount) {
                    $pivotData[$sellerId] = [
                        'total_amount' => $sellerAmount,
                        'status' => 'pending',
                    ];
                }
                $order->sellers()->attach($pivotData);

                // 7. إنشاء سجل الدفع المبدئي
                $order->payment()->create([
                    'amount' => $finalTotal,
                    'payment_gateway' => $data['payment_gateway'],
                    'status' => 'pending',
                ]);

                return $order;
            });

            if ($idempotencyKey) {
                Cache::put("checkout_idempotency:{$user->id}:{$idempotencyKey}", $order->id, now()->addHours(24));
            }

            return $order->load(['items.product', 'sellers', 'shippingAddress', 'coupon', 'payment']);
        });
    }

    /**
     * إلغاء الطلب وإرجاع المخزون واستعادة استخدام الكوبون إذا كان الطلب لا يزال pending.
     */
    public function cancelOrder(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $lockedOrder = Order::with(['items', 'sellers', 'payment'])
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => ['Only pending orders can be cancelled.'],
                ]);
            }

            foreach ($lockedOrder->items as $item) {
                Product::where('id', $item->product_id)->increment('stock', $item->quantity);
            }

            if ($lockedOrder->coupon_id) {
                Coupon::where('id', $lockedOrder->coupon_id)
                    ->where('used_count', '>', 0)
                    ->decrement('used_count');
            }

            foreach ($lockedOrder->sellers as $seller) {
                $lockedOrder->sellers()->updateExistingPivot($seller->id, [
                    'status' => 'cancelled',
                ]);
            }

            if ($lockedOrder->payment && $lockedOrder->payment->status === 'pending') {
                $lockedOrder->payment->update(['status' => 'failed']);
            }

            $lockedOrder->update(['status' => 'cancelled']);

            return $lockedOrder->fresh(['items.product', 'sellers', 'shippingAddress', 'coupon', 'payment']);
        });
    }
}