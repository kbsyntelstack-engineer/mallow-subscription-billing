<?php

use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerUsageController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\UsageController;
use App\Http\Middleware\AuthenticateMerchant;
use Illuminate\Support\Facades\Route;

Route::middleware(AuthenticateMerchant::class)->name('api.')->whereNumber(['merchant', 'plan', 'customer', 'invoice'])->group(function () {
    Route::post('usage', [UsageController::class, 'store'])->middleware('throttle:usage');

    Route::middleware('throttle:api')->group(function () {
        Route::get('merchants/{merchant}/dashboard', [DashboardController::class, 'show']);

        Route::apiResource('plans', PlanController::class);
        Route::apiResource('customers', CustomerController::class)->only(['index', 'store', 'show']);
        Route::get('customers/{customer}/usage', [CustomerUsageController::class, 'show']);
        Route::apiResource('invoices', InvoiceController::class)->only(['index', 'show']);

        Route::post('customers/{customer}/subscription', [SubscriptionController::class, 'store']);
        Route::put('customers/{customer}/subscription', [SubscriptionController::class, 'update']);
        Route::delete('customers/{customer}/subscription', [SubscriptionController::class, 'destroy']);
    });
});
