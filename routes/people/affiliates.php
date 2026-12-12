<?php

use App\Http\Controllers\Admin\People\Affiliate\AffiliateController;
use Illuminate\Support\Facades\Route;

// People > Affiliates: the list, add one; approve / reject a sign-up, suspend / reactivate an approved affiliate.
// An affiliate is addressed by its own public_id (not the profile's numeric id).
// (The program's rules - commission, payouts - are in Payout > Settings: routes/admin-payout.php.)
Route::prefix('people/affiliates')->name('admin.affiliates.')->group(function () {
    Route::get('/', [AffiliateController::class, 'index'])->name('index');
    Route::get('create', [AffiliateController::class, 'create'])->name('create');
    Route::post('/', [AffiliateController::class, 'store'])->name('store');

    Route::prefix('{affiliate:public_id}')->whereUlid('affiliate')->group(function () {
        Route::patch('approve', [AffiliateController::class, 'approve'])->name('approve');
        Route::patch('reject', [AffiliateController::class, 'reject'])->name('reject');
        Route::patch('suspend', [AffiliateController::class, 'suspend'])->name('suspend');
        Route::patch('reactivate', [AffiliateController::class, 'reactivate'])->name('reactivate');
    });
});
