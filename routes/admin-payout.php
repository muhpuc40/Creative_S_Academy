<?php

// Loaded from routes/web.php INSIDE the admin group (login + active admin required).

use App\Http\Controllers\Admin\Payout\PayoutSettingController;
use Illuminate\Support\Facades\Route;

// Payout settings: commission split (affiliate / instructor / admin), payout day, minimum, hold days, methods
Route::get('payout/settings', [PayoutSettingController::class, 'edit'])->name('admin.payout-settings.edit');
Route::put('payout/settings', [PayoutSettingController::class, 'update'])->name('admin.payout-settings.update');
