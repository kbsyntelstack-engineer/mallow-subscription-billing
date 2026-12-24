<?php

use App\Http\Controllers\Web\CustomerController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\InvoiceController;
use App\Http\Controllers\Web\PlanController;
use App\Http\Controllers\Web\SessionController;
use App\Http\Controllers\Web\SubscriptionController;
use App\Http\Middleware\ResolveUserMerchant;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');

    Route::middleware(ResolveUserMerchant::class)->group(function () {
        Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');
        Route::post('dashboard/refresh', [DashboardController::class, 'refresh'])->name('dashboard.refresh');

        Route::resource('plans', PlanController::class)->except('show')->whereNumber('plan');
        Route::resource('customers', CustomerController::class)->only(['index', 'create', 'store', 'show'])->whereNumber('customer');
        Route::singleton('customers.subscription', SubscriptionController::class)->creatable()->destroyable()->only(['store', 'update', 'destroy']);

        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
    });
});
