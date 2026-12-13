<?php

// Loaded from routes/web.php INSIDE the admin group (login + active admin required).

use App\Http\Controllers\Admin\Sales\InvoiceController;
use App\Http\Controllers\Admin\Sales\OrderController;
use App\Http\Controllers\Admin\Sales\PaymentAccountController;
use App\Http\Controllers\Admin\Sales\PaymentComboController;
use App\Http\Controllers\Admin\Sales\PaymentVerificationController;
use App\Http\Controllers\Admin\Sales\PaymentVoucherController;
use App\Http\Controllers\Admin\Sales\RecordPaymentController;
use Illuminate\Support\Facades\Route;

// Orders: list + detail, opened by order number (CSA-2611-0001), not the id; an admin's new order (+ its bill)
Route::get('orders', [OrderController::class, 'index'])->name('admin.orders.index');
Route::get('orders/create', [OrderController::class, 'create'])->name('admin.orders.create');   // before {order}: "create" fits its pattern
Route::post('orders', [OrderController::class, 'store'])->name('admin.orders.store');
Route::post('orders/quote', [OrderController::class, 'quote'])->name('admin.orders.quote');
Route::get('orders/{order:order_no}', [OrderController::class, 'show'])->where('order', '[A-Za-z0-9-]{1,30}')->name('admin.orders.show');

// Payments: submitted by students (TrxID etc.), awaiting (or already given) admin verification; or recorded by an admin
Route::get('payments', [PaymentVerificationController::class, 'index'])->name('admin.payments.index');
Route::get('payments/create', [RecordPaymentController::class, 'create'])->name('admin.payments.create');
Route::post('payments', [RecordPaymentController::class, 'store'])->name('admin.payments.store');
Route::get('payments/{payment}', [PaymentVerificationController::class, 'show'])->whereNumber('payment')->name('admin.payments.show');
Route::patch('payments/{payment}/verify', [PaymentVerificationController::class, 'verify'])->whereNumber('payment')->name('admin.payments.verify');
Route::patch('payments/{payment}/reject', [PaymentVerificationController::class, 'reject'])->whereNumber('payment')->name('admin.payments.reject');
Route::post('invoices/{invoice}/resend', [InvoiceController::class, 'resend'])->whereNumber('invoice')->name('admin.invoices.resend');

// Combo offers: several courses sold together
Route::get('combos', [PaymentComboController::class, 'index'])->name('admin.combos.index');
Route::get('combos/create', [PaymentComboController::class, 'create'])->name('admin.combos.create');
Route::post('combos', [PaymentComboController::class, 'store'])->name('admin.combos.store');
Route::get('combos/{combo}/edit', [PaymentComboController::class, 'edit'])->whereNumber('combo')->name('admin.combos.edit');
Route::put('combos/{combo}', [PaymentComboController::class, 'update'])->whereNumber('combo')->name('admin.combos.update');
Route::delete('combos/{combo}', [PaymentComboController::class, 'destroy'])->whereNumber('combo')->name('admin.combos.destroy');

// Vouchers: one code for one student
Route::get('vouchers', [PaymentVoucherController::class, 'index'])->name('admin.vouchers.index');
Route::post('vouchers', [PaymentVoucherController::class, 'store'])->name('admin.vouchers.store');
Route::post('vouchers/{voucher}/resend', [PaymentVoucherController::class, 'resend'])->whereNumber('voucher')->name('admin.vouchers.resend');
Route::patch('vouchers/{voucher}/cancel', [PaymentVoucherController::class, 'cancel'])->whereNumber('voucher')->name('admin.vouchers.cancel');
Route::delete('vouchers/{voucher}', [PaymentVoucherController::class, 'destroy'])->whereNumber('voucher')->name('admin.vouchers.destroy');

// Accounts: where students send money (bKash/Nagad number, bank account, cash).
Route::get('payment-accounts', [PaymentAccountController::class, 'index'])->name('admin.payment-accounts.index');
Route::post('payment-accounts', [PaymentAccountController::class, 'store'])->name('admin.payment-accounts.store');
Route::put('payment-accounts/{account}', [PaymentAccountController::class, 'update'])->whereNumber('account')->name('admin.payment-accounts.update');
Route::patch('payment-accounts/{account}/toggle', [PaymentAccountController::class, 'toggle'])->whereNumber('account')->name('admin.payment-accounts.toggle');
Route::delete('payment-accounts/{account}', [PaymentAccountController::class, 'destroy'])->whereNumber('account')->name('admin.payment-accounts.destroy');
