<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Shipment\StoreShipmentRequest;
use App\Http\Requests\Api\Shipment\UpdateShipmentRequest;
use App\Http\Resources\ShipmentResource;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\ShipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ShipmentController extends Controller
{
    public function __construct(private readonly ShipmentService $shipmentService) {}

    /**
     * GET /orders/{order}/shipments
     * العميل صاحب الأوردر بيشوف كل الشحنات، والبائع بيشوف شحنته هو بس.
     */
    public function index(Request $request, Order $order): AnonymousResourceCollection
    {
        Gate::authorize('view', $order);

        $user = $request->user();
        $isSellerOnly = $user->isSeller() && ! $user->isAdmin() && $order->user_id !== $user->id;

        $shipments = $order->shipments()
            ->with('seller')
            ->when($isSellerOnly, fn ($q) => $q->where('seller_id', $user->seller->id))
            ->orderBy('id')
            ->get();

        return ShipmentResource::collection($shipments);
    }

    /**
     * GET /seller/shipments
     * كل شحنات البائع الحالي.
     */
    public function sellerIndex(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('access-seller');

        $seller = $request->user()->seller;
        if (! $seller) {
            abort(403, 'Seller profile not found.');
        }

        $shipments = $seller->shipments()
            ->latest()
            ->paginate(15);

        return ShipmentResource::collection($shipments);
    }

    /**
     * GET /shipments/{shipment}
     */
    public function show(Shipment $shipment): ShipmentResource
    {
        Gate::authorize('view', $shipment);

        return new ShipmentResource($shipment->load('seller'));
    }

    /**
     * POST /orders/{order}/shipments
     */
    public function store(StoreShipmentRequest $request, Order $order): JsonResponse
    {
        Gate::authorize('create', [Shipment::class, $order]);

        $seller = $request->user()->seller;
        if (! $seller) {
            abort(403, 'Seller profile not found.');
        }

        $shipment = $this->shipmentService->createShipment($order, $seller, $request->validated());

        return response()->json([
            'message' => 'Shipment created successfully.',
            'data' => new ShipmentResource($shipment->load('seller')),
        ], 201);
    }

    /**
     * PUT|PATCH /shipments/{shipment}
     */
    public function update(UpdateShipmentRequest $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('update', $shipment);

        $shipment = $this->shipmentService->updateShipment($shipment, $request->validated());

        return response()->json([
            'message' => 'Shipment updated successfully.',
            'data' => new ShipmentResource($shipment->load('seller')),
        ]);
    }
}
