<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CoffeeshopController;
use App\Http\Controllers\Api\CoffeeShopOrderController;
use App\Http\Controllers\Api\FeedController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// auth routes
Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// public feed
Route::prefix('feed')->group(function () {
    Route::get('/coffee-shops', [FeedController::class, 'index']);
    Route::get('/coffee-shops/{coffeeShop}', [FeedController::class, 'show']);
});

// coffeeshops
Route::apiResource('coffee-shops', CoffeeshopController::class)->middleware('auth:sanctum');

// products
Route::apiResource('products', ProductController::class)->middleware('auth:sanctum');

// orders
Route::get('/orders/summary', [OrderController::class, 'summary'])
    ->middleware('auth:sanctum')
    ->name('orders.summary');
Route::post('/orders/preview', [OrderController::class, 'preview'])
    ->middleware('auth:sanctum')
    ->name('orders.preview');
Route::apiResource('orders', OrderController::class)
    ->only(['index', 'store', 'show'])
    ->middleware('auth:sanctum');
Route::patch('/orders/{order}/cancel', [OrderController::class, 'cancel'])
    ->middleware('auth:sanctum')
    ->name('orders.cancel');
Route::post('/orders/{order}/reorder', [OrderController::class, 'reorder'])
    ->middleware('auth:sanctum')
    ->name('orders.reorder');

// coffee shop orders
Route::apiResource('coffee-shops.orders', CoffeeShopOrderController::class)
    ->only(['index', 'show', 'update'])
    ->scoped()
    ->middleware('auth:sanctum');

// user routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', function (Request $request) {
        return response()->json($request->user());
    });
    Route::post('/logout', [AuthController::class, 'logout']);
});
