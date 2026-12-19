<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderSeller;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    private const ORDER_RELATIONS = [
        'items.product',
        'sellers',
        'shippingAddress',
        'coupon',
        'payment',
    ];

    /**
     * تنفيذ عملية الشراء وتقسيم الطلب على البائعين داخل Transaction آمنة.
     */
    public function placeOrder(User $user, array $data, ?string $idempotencyKey = null): Order
    {
        $idempotencyKey = $this->normalizeIdempotencyKey($idempotencyKey);

        // 1. فحص سريع من الكاش/الداتابيز قبل أخذ الـ Lock
        if ($idempotencyKey !== null) {
            if ($existingOrder = $this->findExistingOrder($user, $idempotencyKey)) {
                return $existingOrder->load(self::ORDER_RELATIONS);
            }
        }

        $lock = Cache::lock("checkout_lock:{$user->id}", 10);

        return $lock->block(5, function () use ($user, $data, $idempotencyKey) {
            // Double-check بعد أخذ الـ Lock
            if ($idempotencyKey !== null) {
                if ($existingOrder = $this->findExistingOrder($user, $idempotencyKey)) {
                    return $existingOrder->load(self::ORDER_RELATIONS);
                }
            }

            try {
                $order = DB::transaction(function () use ($user, $data, $idempotencyKey) {
                    // 1. تجميع الكميات وترتيب الـ IDs تصاعدياً لمنع الـ Deadlock
                    $groupedItems = [];
                    foreach ($data['items'] as $item) {
                        $productId = (int) $item['product_id'];
                        $groupedItems[$productId] = ($groupedItems[$productId] ?? 0) + (int) $item['quantity'];
                    }
                    ksort($groupedItems);

                    // 2. قفل صفوف المنتجات بنفس الترتيب التصاعدي
                    $products = Product::with('seller')
                        ->whereIn('id', array_keys($groupedItems))
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    $orderItemsPayload = [];
                    $sellerTotals = [];
                    $orderSubtotal = '0.00';

                    foreach ($groupedItems as $productId => $quantity) {
                        $product = $products->get($productId);

                        if (! $product || $product->status !== 'active') {
                            throw ValidationException::withMessages([
                                'items' => ["Product ID {$productId} is unavailable."],
                            ]);
                        }

                        if (! $product->seller || $product->seller->status !== 'active') {
                            throw ValidationException::withMessages([
                                'items' => ["Seller for '{$product->name}' is unavailable."],
                            ]);
                        }

                        if ($product->seller->user_id === $user->id) {
                            throw ValidationException::withMessages([
                                'items' => ["You cannot purchase your own product: {$product->name}."],
                            ]);
                        }

                        if ($product->stock < $quantity) {
                            throw ValidationException::withMessages([
                                'items' => ["Insufficient stock for '{$product->name}'. Available: {$product->stock}."],
                            ]);
                        }

                        $unitPrice = bcadd((string) $product->price, '0', 2);
                        $lineSubtotal = bcmul($unitPrice, (string) $quantity, 2);
                        $orderSubtotal = bcadd($orderSubtotal, $lineSubtotal, 2);

                        $sellerId = $product->seller_id;
                        $sellerTotals[$sellerId] = bcadd($sellerTotals[$sellerId] ?? '0.00', $lineSubtotal, 2);

                        $orderItemsPayload[] = [
                            'product' => $product,
                            'quantity' => $quantity,
                            'price' => $unitPrice,
                            'subtotal' => $lineSubtotal,
                        ];
                    }

                    // 3. التحقق من الكوبون وحساب الخصم بـ bcmath
                    $coupon = null;
                    $discountAmount = '0.00';

                    if (! empty($data['coupon_code'])) {
                        $code = strtoupper(trim($data['coupon_code']));
                        $coupon = Coupon::where('code', $code)->lockForUpdate()->first();

                        if (! $coupon || ! $coupon->isValid()) {
                            throw ValidationException::withMessages([
                                'coupon_code' => ['Invalid or expired coupon code.'],
                            ]);
                        }

                        if ($coupon->seller_id !== null) {
                            if (! isset($sellerTotals[$coupon->seller_id])) {
                                throw ValidationException::withMessages([
                                    'coupon_code' => ['This coupon does not apply to any products in your cart.'],
                                ]);
                            }

                            $discountAmount = $this->calculateCouponDiscount($coupon, $sellerTotals[$coupon->seller_id]);
                            $updatedSellerTotal = bcsub($sellerTotals[$coupon->seller_id], $discountAmount, 2);
                            $sellerTotals[$coupon->seller_id] = bccomp($updatedSellerTotal, '0.00', 2) < 0
                                ? '0.00'
                                : $updatedSellerTotal;
                        } else {
                            // كوبون المنصة العام: الخصم يتحمله الموقع ويُخصم من إجمالي العميل
                            $discountAmount = $this->calculateCouponDiscount($coupon, $orderSubtotal);
                        }

                        $coupon->increment('used_count');
                    }

                    $calculatedTotal = bcsub($orderSubtotal, $discountAmount, 2);
                    $finalTotal = bccomp($calculatedTotal, '0.00', 2) < 0 ? '0.00' : $calculatedTotal;

                    // 4. إنشاء الطلب الرئيسي مع حفظ idempotency_key في الداتابيز
                    $order = Order::create([
                        'user_id' => $user->id,
                        'shipping_address_id' => $data['shipping_address_id'],
                        'coupon_id' => $coupon?->id,
                        'idempotency_key' => $idempotencyKey,
                        'subtotal' => $orderSubtotal,
                        'discount_amount' => $discountAmount,
                        'total_amount' => $finalTotal,
                        'status' => 'pending',
                    ]);

                    // 5. إنشاء عناصر الطلب وخصم المخزون (مرتبة بـ product_id تصاعدياً)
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
                }, 3);
            } catch (UniqueConstraintViolationException $e) {
                // في حالة انتهاء مهلة الـ Lock واصطدام نفس الطلبين بـ unique(user_id, idempotency_key)
                if ($idempotencyKey !== null) {
                    $existingOrder = Order::where('user_id', $user->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();

                    if ($existingOrder) {
                        $this->rememberIdempotencyKey($user, $idempotencyKey, $existingOrder->id);

                        return $existingOrder->load(self::ORDER_RELATIONS);
                    }
                }

                throw $e;
            }

            if ($idempotencyKey !== null) {
                $this->rememberIdempotencyKey($user, $idempotencyKey, $order->id);
            }

            return $order->load(self::ORDER_RELATIONS);
        });
    }

    /**
     * إلغاء الطلب وإرجاع المخزون واستعادة استخدام الكوبون إذا كان الطلب لا يزال pending.
     */
    /**
     * إلغاء الطلب وإرجاع مخزون البائعين النشطين واستعادة استخدام الكوبون إذا كان الطلب لا يزال pending.
     */
    public function cancelOrder(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            // قفل صف الطلب أولاً (نفس ترتيب القفل في PaymentController وOrderController لمنع الـ Deadlock)
            $lockedOrder = Order::where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => ['Only pending orders can be cancelled.'],
                ]);
            }

            // جلب البائعين اللي لسه متلغوش فقط عشان المخزون ميرجعش مرتين
            $activeSellerIds = OrderSeller::where('order_id', $lockedOrder->id)
                ->where('status', '!=', 'cancelled')
                ->pluck('seller_id');

            if ($activeSellerIds->isNotEmpty()) {
                // ترتيب العناصر بـ product_id قبل إرجاع المخزون لمنع الـ Deadlock
                $items = $lockedOrder->items()
                    ->whereHas('product', fn($q) => $q->whereIn('seller_id', $activeSellerIds))
                    ->orderBy('product_id')
                    ->get();

                foreach ($items as $item) {
                    Product::where('id', $item->product_id)->increment('stock', $item->quantity);
                }
            }

            if ($lockedOrder->coupon_id) {
                Coupon::where('id', $lockedOrder->coupon_id)
                    ->where('used_count', '>', 0)
                    ->decrement('used_count');
            }

            // تحديث البائعين غير الملغيين وحالة الدفع في استعلام واحد لكل جدول
            OrderSeller::where('order_id', $lockedOrder->id)
                ->where('status', '!=', 'cancelled')
                ->update(['status' => 'cancelled']);

            Payment::where('order_id', $lockedOrder->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);

            $lockedOrder->update(['status' => 'cancelled']);

            return $lockedOrder->fresh(['items.product', 'sellers', 'shippingAddress', 'coupon', 'payment']);
        }, 3);
    }

    private function normalizeIdempotencyKey(?string $idempotencyKey): ?string
    {
        if ($idempotencyKey === null) {
            return null;
        }

        $trimmed = trim($idempotencyKey);
        if ($trimmed === '') {
            return null;
        }

        if (mb_strlen($trimmed) > 100) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['The Idempotency-Key header may not exceed 100 characters.'],
            ]);
        }

        return $trimmed;
    }

    private function idempotencyCacheKey(User $user, string $idempotencyKey): string
    {
        return "checkout_idempotency:{$user->id}:{$idempotencyKey}";
    }

    private function rememberIdempotencyKey(User $user, string $idempotencyKey, int $orderId): void
    {
        Cache::put($this->idempotencyCacheKey($user, $idempotencyKey), $orderId, now()->addHours(24));
    }

    private function findExistingOrder(User $user, string $idempotencyKey): ?Order
    {
        $cachedOrderId = Cache::get($this->idempotencyCacheKey($user, $idempotencyKey));
        if ($cachedOrderId) {
            $order = Order::where('user_id', $user->id)->find($cachedOrderId);
            if ($order) {
                return $order;
            }
        }

        // Fallback من الداتابيز لو الكاش اتمسح أو Redis وقع
        $order = Order::where('user_id', $user->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($order) {
            $this->rememberIdempotencyKey($user, $idempotencyKey, $order->id);
        }

        return $order;
    }

    private function calculateCouponDiscount(Coupon $coupon, string $baseAmount): string
    {
        $base = bcadd($baseAmount, '0', 2);

        if ($coupon->discount_type === 'percent') {
            $rawDiscount = bcdiv(
                bcmul($base, (string) $coupon->discount_value, 6),
                '100',
                6
            );

            // تقريب half-up لأقرب رقمين عشريين بدون قص قبل الجمع
            $discount = bcadd(bcadd($rawDiscount, '0.005', 6), '0', 2);
        } else {
            $discount = bcadd((string) $coupon->discount_value, '0', 2);
        }

        return bccomp($discount, $base, 2) === 1 ? $base : $discount;
    }
}
