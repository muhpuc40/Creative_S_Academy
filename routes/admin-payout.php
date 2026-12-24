<?php

// Loaded from routes/web.php INSIDE the admin group (login + active admin required).

use App\Http\Controllers\Admin\Payout\PayoutDecisionController;
use App\Http\Controllers\Admin\Payout\PayoutRequestController;
use App\Http\Controllers\Admin\Payout\PayoutSettingController;
use Illuminate\Support\Facades\Route;

// Payout settings: commission split (affiliate / instructor / admin), payout day, minimum, hold days, methods
Route::get('payout/settings', [PayoutSettingController::class, 'edit'])->name('admin.payout-settings.edit');
Route::put('payout/settings', [PayoutSettingController::class, 'update'])->name('admin.payout-settings.update');

// Sales > Payouts: every payout request of affiliates and instructors. type = whose request it is.
Route::get('payout/requests', [PayoutRequestController::class, 'index'])->name('admin.payout-requests.index');
Route::prefix('payout/requests/{type}/{payout}')->where(['type' => 'affiliate|instructor', 'payout' => '[0-9]+'])
    ->name('admin.payout-requests.')->group(function () {
        Route::get('/', [PayoutRequestController::class, 'show'])->name('show');
        Route::patch('pay', [PayoutDecisionController::class, 'pay'])->name('pay');
        Route::patch('reject', [PayoutDecisionController::class, 'reject'])->name('reject');
    });
