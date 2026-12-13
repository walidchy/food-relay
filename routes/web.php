<?php

use App\Http\Controllers\DonationController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'relay')->name('login');
Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:8,1');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy']);
    Route::prefix('api')->group(function () {
        Route::get('/workspace', [DonationController::class, 'workspace']);
        Route::get('/donations/export', [DonationController::class, 'export']);
        Route::post('/donations', [DonationController::class, 'store']);
        Route::get('/donations/{id}', [DonationController::class, 'show'])->whereNumber('id');
        Route::post('/donations/{id}/pickup', [DonationController::class, 'schedulePickup'])->whereNumber('id');
        Route::post('/donations/{id}/collect', [DonationController::class, 'collect'])->whereNumber('id');
        Route::post('/donations/{id}/allocations', [DonationController::class, 'allocate'])->whereNumber('id');
        Route::post('/donations/{id}/allocations/{allocationId}/dispatch', [DonationController::class, 'dispatch'])
            ->whereNumber(['id', 'allocationId']);
        Route::post('/donations/{id}/allocations/{allocationId}/cancel', [DonationController::class, 'cancelAllocation'])
            ->whereNumber(['id', 'allocationId']);
        Route::post('/donations/{id}/allocations/{allocationId}/receive', [DonationController::class, 'receive'])
            ->whereNumber(['id', 'allocationId']);
        Route::post('/donations/{id}/allocations/{allocationId}/resolve', [DonationController::class, 'resolve'])
            ->whereNumber(['id', 'allocationId']);
    });
});
