
namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function checkout(
        User $user,
        array $shippingAddress,
        string $idempotencyKey
    ): Order {

        $cache = Cache::store('redis');

        // Prevent simultaneous modifications to this user's cart.
        return $cache->locK("cart-lock:{$user->id}", 30)
            ->block(10, function () use (
                $user,
                $shippingAddress,
                $idempotencyKey,
                $cache
            ) {

                // 1. Prevent duplicate orders on retries.

                $existingOrder = Order::query()
                    ->where('user_id', $user->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingOrder) {

                    $cache->forget("cart:user:{$user->id}");

                    return $existingOrder->load(
                        'sellerOrders.items'
                    );
                }

                // 2. Get the cart from Redis.

                $cartKey = "cart:user:{$user->id}";

                $cart = $cache->get($cartKey, []);

                if (empty($cart)) {
                    throw ValidationException::withMessages([
                        'cart' => 'Your cart is empty.'
                    ]);
                }

                // 3. Create everything inside one DB transaction.

                $order = DB::transaction(function () use (
                    $user,
                    $shippingAddress,
                    $idempotencyKey,
                    $cart
                ) {

                    // Get product IDs from cart.

                    $productIds = collect(array_keys($cart))
                        ->map(fn ($id) => (int) $id)
                        ->sort()
                        ->values();

                    // Fetch products and lock their rows.

                    $products = Product::query()
                        ->whereIn('id', $productIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    if ($products->count() !== $productIds->count()) {
                        throw ValidationException::withMessages([
                            'cart' => 'Some products no longer exist.'
                        ]);
                    }

                    // 4. Verify products and quantities.

                    foreach ($products as $product) {

                        $quantity = (int) $cart[$product->id]['quantity'];

                        if (
                            $product->status !== 'active' ||
                            $quantity < 1 ||
                            $quantity > $product->stock
                        ) {
                            throw ValidationException::withMessages([
                                'cart' => "Product {$product->name} is unavailable."
                            ]);
                        }
                    }

                    // 5. Lock and verify sellers.

                    $sellerIds = $products->pluck('seller_id')
                        ->unique()
                        ->sort()
                        ->values();

                    $sellers = Seller::query()
                        ->whereIn('id', $sellerIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    foreach ($sellerIds as $sellerId) {

                        $seller = $sellers->get($sellerId);

                        if (!$seller || $seller->status !== 'active') {

                            throw ValidationException::withMessages([
                                'cart' => "Seller {$sellerId} is unavailable."
                            ]);
                        }
                    }

                    // 6. Group products by seller_id.

                    $groupedProducts = $products->groupBy('seller_id');

                    // 7. Calculate the main subtotal.

                    $grandSubtotal = '0.00';

                    foreach ($products as $product) {

                        $quantity = (int) $cart[$product->id]['quantity'];

                        $lineTotal = bcmul(
                            (string) $product->price,
                            (string) $quantity,
                            2
                        );

                        $grandSubtotal = bcadd(
                            $grandSubtotal,
                            $lineTotal,
                            2
                        );
                    }

                    // 8. Create the parent order.

                    $order = Order::create([

                        'user_id' => $user->id,

                        'order_number' => 'ORD-' . Str::upper(
                            Str::random(12)
                        ),

                        'idempotency_key' => $idempotencyKey,

                        'status' => 'pending',

                        'payment_status' => 'pending',

                        'subtotal' => $grandSubtotal,

                        'discount_total' => '0.00',

                        'shipping_total' => '0.00',

                        'tax_total' => '0.00',

                        'grand_total' => $grandSubtotal,

                        'currency' => 'EGP',

                        'shipping_address' => $shippingAddress,

                        'placed_at' => now(),
                    ]);

                    // 9. Create one seller order for each seller.

                    foreach ($groupedProducts as $sellerId => $sellerProducts) {

                        $sellerSubtotal = '0.00';

                        // Calculate this seller's subtotal.

                        foreach ($sellerProducts as $product) {

                            $quantity = (int) $cart[$product->id]['quantity'];

                            $lineTotal = bcmul(
                                (string) $product->price,
                                (string) $quantity,
                                2
                            );

                            $sellerSubtotal = bcadd(
                                $sellerSubtotal,
                                $lineTotal,
                                2
                            );
                        }

                        // Create seller sub-order.

                        $sellerOrder = $order->sellerOrders()->create([

                            'seller_id' => $sellerId,

                            'sub_order_number' =>
                                "ORD-{$order->id}-SELLER-{$sellerId}",

                            'status' => 'pending',

                            'subtotal' => $sellerSubtotal,

                            'discount_total' => '0.00',

                            'shipping_total' => '0.00',

                            'tax_total' => '0.00',

                            'total_amount' => $sellerSubtotal,

                            'commission_amount' => '0.00',

                            'seller_net_amount' => $sellerSubtotal,
                        ]);

                        // 10. Create order items.

                        foreach ($sellerProducts as $product) {

                            $quantity = (int) $cart[$product->id]['quantity'];

                            $unitPrice = (string) $product->price;

                            $lineTotal = bcmul(
                                $unitPrice,
                                (string) $quantity,
                                2
                            );

                            $sellerOrder->items()->create([

                                'product_id' => $product->id,

                                'product_name' => $product->name,

                                'product_sku' => $product->sku,

                                'product_image' => $product->image,

                                'quantity' => $quantity,

                                'unit_price' => $unitPrice,

                                'discount_amount' => '0.00',

                                'tax_amount' => '0.00',

                                'line_total' => $lineTotal,

                                'product_options' => null,
                            ]);

                            // 11. Decrease product stock.

                            $product->decrement('stock', $quantity);
                        }
                    }

                    return $order;
                }, 3);

                // 12. Clear Redis only after DB transaction succeeds.

                $cache->forget($cartKey);

                return $order->load(
                    'sellerOrders.seller',
                    'sellerOrders.items'
                );
            });
    }
} 