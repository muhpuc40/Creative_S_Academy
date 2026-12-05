<?php

use App\Http\Controllers\Admin\People\Student\StudentActionController;
use App\Http\Controllers\Admin\People\Student\StudentController;
use Illuminate\Support\Facades\Route;

// People > Students
Route::prefix('people/students')->name('admin.students.')->group(function () {
    Route::get('/', [StudentController::class, 'index'])->name('index');
    Route::get('create', [StudentController::class, 'create'])->name('create');
    Route::post('/', [StudentController::class, 'store'])->name('store');

    Route::prefix('{student}')->whereNumber('student')->group(function () {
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
