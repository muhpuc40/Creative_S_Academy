<?php

use App\Http\Controllers\Admin\People\Instructor\InstructorController;
use Illuminate\Support\Facades\Route;

// People > Instructors: the list, add one; approve / reject a sign-up, suspend / reactivate an approved instructor.
// An instructor is addressed by public_id, never the numeric id.
Route::prefix('people/instructors')->name('admin.instructors.')->group(function () {
    Route::get('/', [InstructorController::class, 'index'])->name('index');
    Route::get('create', [InstructorController::class, 'create'])->name('create');
    Route::post('/', [InstructorController::class, 'store'])->name('store');

    Route::prefix('{instructor:public_id}')->whereUlid('instructor')->group(function () {
        Route::get('/', [InstructorController::class, 'show'])->name('show');                  // their Complete profile details
        Route::get('id-document', [InstructorController::class, 'document'])->name('document'); // the ID scan (private file)
        Route::patch('approve', [InstructorController::class, 'approve'])->name('approve');
        Route::patch('reject', [InstructorController::class, 'reject'])->name('reject');
        Route::patch('suspend', [InstructorController::class, 'suspend'])->name('suspend');
        Route::patch('reactivate', [InstructorController::class, 'reactivate'])->name('reactivate');
    });
});
