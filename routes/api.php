<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\SellerController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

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
});