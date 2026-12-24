<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ProductController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware('throttle:api')
    ->group(function (): void {
        // Kimlik Doğrulama (Sanctum Token)
        Route::post('/auth/login', [AuthController::class, 'login'])
            ->middleware('throttle:api-auth')
            ->name('auth.login');

        // Herkese Açık Katalog
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product:slug}', [ProductController::class, 'show'])->name('products.show');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/{category:slug}', [CategoryController::class, 'show'])->name('categories.show');

        // Token Korumalı Uç Noktalar
        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
            Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

            Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
            Route::post('/cart', [CartController::class, 'store'])
                ->middleware('throttle:api-write')
                ->name('cart.store');
            Route::post('/cart/items', [CartController::class, 'store'])
                ->middleware('throttle:api-write')
                ->name('cart.items.store');
            Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])
                ->middleware('throttle:api-write')
                ->whereNumber('cartItem')
                ->name('cart.items.update');
            Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])
                ->middleware('throttle:api-write')
                ->whereNumber('cartItem')
                ->name('cart.items.destroy');

            Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
            Route::post('/orders', [OrderController::class, 'store'])
                ->middleware('throttle:api-write')
                ->name('orders.store');
            Route::get('/orders/{order}', [OrderController::class, 'show'])
                ->whereNumber('order')
                ->name('orders.show');
        });
    });
