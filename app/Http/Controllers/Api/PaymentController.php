<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Payment\ProcessPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function show(Order $order): PaymentResource
    {
        Gate::authorize('view', $order);

        if (! $order->payment) {
            abort(404, 'Payment record not found for this order.');
        }

        return new PaymentResource($order->payment);
    }

    public function pay(ProcessPaymentRequest $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        if ($order->status === 'cancelled') {
            return response()->json([
                'message' => 'Cannot pay for a cancelled order.',
            ], 422);
        }

        $payment = $order->payment;

        if (! $payment) {
            return response()->json([
                'message' => 'Payment record not found.',
            ], 404);
        }

        if ($payment->status === 'paid') {
            return response()->json([
                'message' => 'This order has already been paid.',
                'data' => new PaymentResource($payment),
            ], 422);
        }

        DB::transaction(function () use ($request, $order, $payment) {
            $payment->update([
                'status' => 'paid',
                'paid_at' => now(),
                'transaction_id' => $request->input('transaction_id') ?? 'TXN-' . strtoupper(Str::random(12)),
            ]);

            if ($order->status === 'pending') {
                $order->update(['status' => 'processing']);
            }
        });

        return response()->json([
            'message' => 'Payment confirmed successfully.',
            'data' => new PaymentResource($payment->fresh()),
        ]);
    }
}