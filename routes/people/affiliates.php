<?php

use App\Http\Controllers\Admin\People\Affiliate\AffiliateActionController;
use App\Http\Controllers\Admin\People\Affiliate\AffiliateController;
use App\Http\Controllers\Admin\People\Affiliate\AffiliateDetailsController;
use Illuminate\Support\Facades\Route;

// People > Affiliates: the list, add one, an affiliate's page (Profile / Referrals / Earnings / Action tabs);
// approve / reject a sign-up, suspend / reactivate an approved affiliate's program.
// An affiliate is addressed by its own public_id (not the profile's numeric id).
// (The program's rules - commission, payouts - are in Payout > Settings: routes/admin-payout.php.)
Route::prefix('people/affiliates')->name('admin.affiliates.')->group(function () {
    Route::get('/', [AffiliateController::class, 'index'])->name('index');
    Route::get('create', [AffiliateController::class, 'create'])->name('create');
    Route::post('/', [AffiliateController::class, 'store'])->name('store');

    Route::prefix('{affiliate:public_id}')->whereUlid('affiliate')->group(function () {
        Route::get('/', [AffiliateController::class, 'show'])->name('show');                  // their page (Profile / Referrals / Earnings / Action)
        Route::get('id-document', [AffiliateController::class, 'document'])->name('document'); // the ID scan (private file)
        Route::patch('details/{section}', [AffiliateDetailsController::class, 'update'])                  // Profile tab edit dialogs
            ->whereIn('section', ['personal', 'payment', 'identity', 'work'])->name('details');
        Route::patch('approve', [AffiliateController::class, 'approve'])->name('approve');
        Route::patch('reject', [AffiliateController::class, 'reject'])->name('reject');
        Route::patch('suspend', [AffiliateController::class, 'suspend'])->name('suspend');
        Route::patch('reactivate', [AffiliateController::class, 'reactivate'])->name('reactivate');

        // Action tab: the login account (the program status above is separate)
        Route::prefix('account')->name('account.')->group(function () {
            Route::patch('suspend', [AffiliateActionController::class, 'suspend'])->name('suspend');
            Route::patch('reactivate', [AffiliateActionController::class, 'reactivate'])->name('reactivate');
            Route::post('logout', [AffiliateActionController::class, 'logout'])->name('logout');
            Route::post('force-logout', [AffiliateActionController::class, 'forceLogout'])->name('force-logout');
            Route::put('password', [AffiliateActionController::class, 'password'])->name('password');
        });
    });
});
