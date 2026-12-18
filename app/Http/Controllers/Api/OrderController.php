<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Order\StoreOrderRequest;
use App\Http\Requests\Api\Order\UpdateSellerOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService)
    {
    }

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
                'items' => fn ($q) => $q->whereHas('product', fn ($pq) => $pq->where('seller_id', $seller->id))->with('product'),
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
                'sellers' => fn ($q) => $q->where('sellers.id', $sellerId),
                'items' => fn ($q) => $q->whereHas('product', fn ($pq) => $pq->where('seller_id', $sellerId))->with('product'),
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
        $newStatus = $request->input('status');

        $seller->sharedOrders()->updateExistingPivot($order->id, [
            'status' => $newStatus,
        ]);

        // تحديث حالة الطلب الرئيسي تلقائياً بناءً على حالات البائعين
        $statuses = $order->sellers()->pluck('order_seller.status');

        if ($statuses->every(fn ($s) => $s === 'delivered')) {
            $order->update(['status' => 'completed']);
        } elseif ($statuses->every(fn ($s) => $s === 'cancelled')) {
            $order->update(['status' => 'cancelled']);
        } elseif ($statuses->contains(fn ($s) => in_array($s, ['processing', 'shipped', 'delivered']))) {
            if ($order->status === 'pending') {
                $order->update(['status' => 'processing']);
            }
        }

        return response()->json([
            'message' => 'Seller order status updated successfully.',
        ]);
    }
}