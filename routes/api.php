<?php

use App\Http\Controllers\Api\AddressController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SellerController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});
// مسارات عامة (Public)
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product:product_slug}', [ProductController::class, 'show']);


Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{category:category_slug}', [CategoryController::class, 'show']);     //category:slug  =   (category->slug)

Route::get('/sellers', [SellerController::class, 'index']);
Route::get('/sellers/{seller:store_slug}', [SellerController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::put('/categories/{category:category_slug}', [CategoryController::class, 'update']);
    Route::delete('/categories/{category:category_slug}', [CategoryController::class, 'destroy']);

    Route::post('/sellers', [SellerController::class, 'store']);
    Route::put('/sellers/{seller:store_slug}', [SellerController::class, 'update']);
    Route::get('/admin/sellers', [SellerController::class, 'adminIndex']);


    Route::get('/seller/products', [ProductController::class, 'myProducts']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::put('/products/{product:product_slug}', [ProductController::class, 'update']);
    Route::delete('/products/{product:product_slug}', [ProductController::class, 'destroy']);


    Route::post('/coupons/check', [CouponController::class, 'check'])->middleware('throttle:10,1');
    Route::apiResource('coupons', CouponController::class);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);

    Route::get('/seller/orders', [OrderController::class, 'sellerOrders']);
    Route::patch('/seller/orders/{order}/status', [OrderController::class, 'updateSellerStatus']);

    Route::get('/admin/orders', [OrderController::class, 'adminIndex']);

    // مسارات الدفع
    Route::get('/orders/{order}/payment', [PaymentController::class, 'show']);
    Route::post('/orders/{order}/pay', [PaymentController::class, 'pay']);

    Route::apiResource('addresses', AddressController::class);
});