<?php

use App\Http\Controllers\Admin\People\Student\StudentActionController;
use App\Http\Controllers\Admin\People\Student\StudentController;
use Illuminate\Support\Facades\Route;

// People > Students (a student's pages are addressed by public_id, never the numeric id)
Route::prefix('people/students')->name('admin.students.')->group(function () {
    Route::get('/', [StudentController::class, 'index'])->name('index');
    Route::get('search', [StudentController::class, 'search'])->name('search');   // JSON, for the student search on Sales pages
    Route::get('create', [StudentController::class, 'create'])->name('create');
    Route::post('/', [StudentController::class, 'store'])->name('store');

    Route::prefix('{student:public_id}')->whereUlid('student')->group(function () {
        Route::get('/', [StudentController::class, 'show'])->name('show');
        Route::put('/', [StudentController::class, 'update'])->name('update');

        // Action tab
        Route::patch('suspend', [StudentActionController::class, 'suspend'])->name('suspend');
        Route::patch('reactivate', [StudentActionController::class, 'reactivate'])->name('reactivate');
        Route::post('logout', [StudentActionController::class, 'logout'])->name('logout');
        Route::post('force-logout', [StudentActionController::class, 'forceLogout'])->name('force-logout');
        Route::put('password', [StudentActionController::class, 'password'])->name('password');
    });
});
