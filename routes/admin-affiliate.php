<?php

// Loaded from routes/web.php INSIDE the admin group (login + active admin required).

use App\Http\Controllers\Admin\Affiliate\AffiliateController;
use Illuminate\Support\Facades\Route;

// (The program's rules - commission, cookie days, payouts - are in Payout > Settings: routes/admin-payout.php.)

// Affiliates: list + approve/reject a pending one, suspend/reactivate an approved one.
Route::get('affiliates', [AffiliateController::class, 'index'])->name('admin.affiliates.index');
Route::patch('affiliates/{profile}/approve', [AffiliateController::class, 'approve'])->name('admin.affiliates.approve');
Route::patch('affiliates/{profile}/reject', [AffiliateController::class, 'reject'])->name('admin.affiliates.reject');
Route::patch('affiliates/{profile}/suspend', [AffiliateController::class, 'suspend'])->name('admin.affiliates.suspend');
Route::patch('affiliates/{profile}/reactivate', [AffiliateController::class, 'reactivate'])->name('admin.affiliates.reactivate');
