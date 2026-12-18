<?php

// Loaded from routes/web.php inside the admin group.

use App\Http\Controllers\Admin\Communication\EmailComposerController;
use App\Http\Controllers\Admin\Communication\SmsComposerController;
use App\Http\Controllers\Admin\Communication\SupportTicketController;
use Illuminate\Support\Facades\Route;

Route::get('communication/email', [EmailComposerController::class, 'create'])
    ->name('admin.communication.email.create');
Route::post('communication/email/image', [EmailComposerController::class, 'uploadImage'])
    ->name('admin.communication.email.image');
Route::post('communication/email', [EmailComposerController::class, 'send'])
    ->middleware('throttle:10,1,compose-email') // named: unnamed throttles share one counter per admin
    ->name('admin.communication.email.send');

Route::get('communication/sms', [SmsComposerController::class, 'create'])
    ->name('admin.communication.sms.create');
Route::post('communication/sms', [SmsComposerController::class, 'send'])
    ->middleware('throttle:10,1,compose-sms')
    ->name('admin.communication.sms.send');

Route::view('communication/softphone', 'admin.communication.softphone')
    ->name('admin.communication.softphone.index');

// Support tickets of students, affiliates and instructors (a ticket by its number, TKT-2612-0001)
Route::get('support', [SupportTicketController::class, 'index'])->name('admin.support.index');
Route::get('support/attachments/{attachment}', [SupportTicketController::class, 'attachment'])->whereNumber('attachment')->name('admin.support.attachment');
Route::prefix('support/{ticket:ticket_no}')->where(['ticket' => 'TKT-[0-9]{4}-[0-9]{4,}'])->group(function () {
    Route::get('/', [SupportTicketController::class, 'show'])->name('admin.support.show');
    Route::post('replies', [SupportTicketController::class, 'reply'])->middleware('throttle:30,1,support-reply')->name('admin.support.reply');
    Route::post('close', [SupportTicketController::class, 'close'])->name('admin.support.close');
});
