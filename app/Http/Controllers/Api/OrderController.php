<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Order\StoreOrderRequest;
use App\Http\Requests\Api\Order\UpdateSellerOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderSeller;
use App\Models\Payment;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = $request->user()
            ->orders()
            ->with(['items.product', 'payment', 'shippingAddress'])
            ->latest()
            ->paginate(15);

        return OrderResource::collection($orders);
    }

    public function adminIndex(): AnonymousResourceCollection
    {
        Gate::authorize('access-admin');

        $orders = Order::with(['user', 'items.product', 'sellers', 'payment'])
            ->latest()
            ->paginate(15);

        return OrderResource::collection($orders);
    }

    public function sellerOrders(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('access-seller');

        $seller = $request->user()->seller;
        if (! $seller) {
            abort(403, 'Seller profile not found.');
        }

        $orders = $seller->sharedOrders()
            ->with([
                'user',
                'shippingAddress',
                'sellers' => fn($q) => $q->where('sellers.id', $seller->id),
                'items' => fn($q) => $q
                    ->whereHas('product', fn($pq) => $pq->where('seller_id', $seller->id))
                    ->with('product'),
            ])
            ->latest()
            ->paginate(15);

        return OrderResource::collection($orders);
    }

    public function show(Request $request, Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        $user = $request->user();
        $isSellerOnly = $user->isSeller() && ! $user->isAdmin() && $order->user_id !== $user->id;

        if ($isSellerOnly) {
            $sellerId = $user->seller->id;
            $order->load([
                'user',
                'shippingAddress',
                'sellers' => fn($q) => $q->where('sellers.id', $sellerId),
                'items' => fn($q) => $q
                    ->whereHas('product', fn($pq) => $pq->where('seller_id', $sellerId))
                    ->with('product'),
            ]);
        } else {
            $order->load(['user', 'items.product', 'sellers', 'shippingAddress', 'coupon', 'payment']);
        }

        return new OrderResource($order);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->placeOrder(
            $request->user(),
            $request->validated(),
            $request->header('Idempotency-Key')
        );

        return response()->json([
            'message' => 'Order placed successfully.',
            'data' => new OrderResource($order),
        ], 201);
    }

    public function cancel(Order $order): JsonResponse
    {
        Gate::authorize('cancel', $order);

        $cancelledOrder = $this->orderService->cancelOrder($order);

        return response()->json([
            'message' => 'Order cancelled successfully.',
            'data' => new OrderResource($cancelledOrder),
        ]);
    }

    public function updateSellerStatus(UpdateSellerOrderStatusRequest $request, Order $order): JsonResponse
    {
        Gate::authorize('updateSellerStatus', $order);

        $seller = $request->user()->seller;
        if (! $seller) {
            abort(403, 'Seller profile not found.');
        }

        $newStatus = $request->input('status');

        // خريطة الانتقالات المسموحة (State Machine)
        $allowedTransitions = [
            'pending' => ['processing', 'cancelled'],
            'processing' => ['shipped', 'cancelled'],
            'shipped' => ['delivered'],
            'delivered' => [],
            'cancelled' => [],
        ];

        $result = DB::transaction(function () use ($order, $seller, $newStatus, $allowedTransitions) {
            // قفل الطلب الرئيسي أولاً (نفس ترتيب القفل في OrderService وPaymentController لمنع الـ Deadlock)
            $lockedOrder = Order::where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedOrder->status, ['cancelled', 'completed'], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot update seller status for a {$lockedOrder->status} order."],
                ]);
            }

            $orderSeller = OrderSeller::where('order_id', $lockedOrder->id)
                ->where('seller_id', $seller->id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentStatus = $orderSeller->status;

            if (! in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => ["Invalid status transition from '{$currentStatus}' to '{$newStatus}'."],
                ]);
            }

            $orderSeller->update(['status' => $newStatus]);

            // إرجاع مخزون منتجات البائع عند إلغاء نصيبه
            if ($newStatus === 'cancelled') {
                $sellerItems = $lockedOrder->items()
                    ->whereHas('product', fn($q) => $q->where('seller_id', $seller->id))
                    ->orderBy('product_id')
                    ->get();

                foreach ($sellerItems as $item) {
                    Product::where('id', $item->product_id)->increment('stock', $item->quantity);
                }
            }

            // تحديث حالة الطلب الرئيسي تلقائياً بناءً على حالات جميع البائعين
            $statuses = OrderSeller::where('order_id', $lockedOrder->id)->pluck('status');

            if ($statuses->every(fn($s) => $s === 'cancelled')) {
                if ($lockedOrder->coupon_id) {
                    Coupon::where('id', $lockedOrder->coupon_id)
                        ->where('used_count', '>', 0)
                        ->decrement('used_count');
                }

                Payment::where('order_id', $lockedOrder->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);

                $lockedOrder->update(['status' => 'cancelled']);
            } elseif ($statuses->reject(fn($s) => $s === 'cancelled')->every(fn($s) => $s === 'delivered')) {
                // بيوصل هنا فقط لو فيه على الأقل بائع واحد غير cancelled، وكل غير الملغيين delivered
                $lockedOrder->update(['status' => 'completed']);
            } elseif ($statuses->contains(fn($s) => in_array($s, ['processing', 'shipped', 'delivered'], true))) {
                if ($lockedOrder->status === 'pending') {
                    $lockedOrder->update(['status' => 'processing']);
                }
            }

            return [
                'order_status' => $lockedOrder->status,
                'seller_status' => $newStatus,
            ];
        }, 3);

        return response()->json([
            'message' => 'Seller order status updated successfully.',
            'data' => $result,
        ]);
    }
}
