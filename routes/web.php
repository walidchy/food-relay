<?php

use App\Http\Controllers\DonationController;
use App\Http\Controllers\DonationIndexController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\TeamController;
use App\Http\Middleware\RequireCurrentAccess;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->view('relay')->header('Cache-Control', 'private, no-store'))->name('login');
Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:8,1');
Route::post('/api/invitations/preview', [InvitationController::class, 'preview'])->middleware('throttle:20,1');
Route::post('/api/invitations/accept', [InvitationController::class, 'accept'])->middleware('throttle:20,1');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy']);
    Route::prefix('api')->middleware(RequireCurrentAccess::class)->group(function () {
        Route::get('/workspace', [DonationController::class, 'workspace']);
        Route::post('/account/password', [SessionController::class, 'changePassword'])->middleware('throttle:6,1,account-password');
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread', [NotificationController::class, 'unread']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');
        Route::get('/team', [TeamController::class, 'index']);
        Route::post('/team/organizations', [TeamController::class, 'createPartner']);
        Route::post('/team/organizations/{id}/contact', [TeamController::class, 'updateContact'])->whereNumber('id');
        Route::post('/team/invitations', [TeamController::class, 'invite']);
        Route::post('/team/invitations/{id}/revoke', [TeamController::class, 'revoke'])->whereNumber('id');
        Route::post('/team/members/{id}/access', [TeamController::class, 'changeAccess'])->whereNumber('id');
        Route::get('/donations/report', [ReportController::class, 'show']);
        Route::get('/donations/export', [ReportController::class, 'export']);
        Route::get('/donations', DonationIndexController::class);
        Route::post('/donations', [DonationController::class, 'store']);
        Route::get('/donations/{id}', [DonationController::class, 'show'])->whereNumber('id');
        Route::patch('/donations/{id}', [DonationController::class, 'update'])->whereNumber('id');
        Route::post('/donations/{id}/pickup', [DonationController::class, 'schedulePickup'])->whereNumber('id');
        Route::post('/donations/{id}/collect', [DonationController::class, 'collect'])->whereNumber('id');
        Route::post('/donations/{id}/collect/correct', [DonationController::class, 'correctCollection'])->whereNumber('id');
        Route::post('/donations/{id}/account-unallocated', [DonationController::class, 'accountUnallocated'])->whereNumber('id');
        Route::post('/donations/{id}/cancel', [DonationController::class, 'cancelDonation'])->whereNumber('id');
        Route::post('/donations/{id}/allocations', [DonationController::class, 'allocate'])->whereNumber('id');
        Route::post('/donations/{id}/allocations/{allocationId}/dispatch', [DonationController::class, 'dispatch'])
            ->whereNumber(['id', 'allocationId']);
        Route::post('/donations/{id}/allocations/{allocationId}/follow-ups', [DonationController::class, 'followUpReceipt'])
            ->whereNumber(['id', 'allocationId']);
        Route::post('/donations/{id}/allocations/{allocationId}/cancel', [DonationController::class, 'cancelAllocation'])
            ->whereNumber(['id', 'allocationId']);
        Route::post('/donations/{id}/allocations/{allocationId}/receive', [DonationController::class, 'receive'])
            ->whereNumber(['id', 'allocationId']);
        Route::post('/donations/{id}/allocations/{allocationId}/receive/correct', [DonationController::class, 'correctReceipt'])
            ->whereNumber(['id', 'allocationId']);
        Route::post('/donations/{id}/allocations/{allocationId}/resolve', [DonationController::class, 'resolve'])
            ->whereNumber(['id', 'allocationId']);
    });
});
