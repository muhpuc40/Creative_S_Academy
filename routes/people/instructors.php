<?php

use App\Http\Controllers\Admin\People\Instructor\InstructorActionController;
use App\Http\Controllers\Admin\People\Instructor\InstructorController;
use App\Http\Controllers\Admin\People\Instructor\InstructorDetailsController;
use App\Models\Batch;
use Illuminate\Support\Facades\Route;

// People > Instructors: the list, add one, an instructor's page (Profile / Batches / Action tabs);
// approve / reject a sign-up, suspend / reactivate an approved instructor.
// An instructor is addressed by public_id, never the numeric id.
Route::prefix('people/instructors')->name('admin.instructors.')->group(function () {
    Route::get('/', [InstructorController::class, 'index'])->name('index');
    Route::get('create', [InstructorController::class, 'create'])->name('create');
    Route::post('/', [InstructorController::class, 'store'])->name('store');

    Route::prefix('{instructor:public_id}')->whereUlid('instructor')->group(function () {
        Route::get('/', [InstructorController::class, 'show'])->name('show');                  // their page (Profile / Action)
        Route::get('id-document', [InstructorController::class, 'document'])->name('document'); // the ID scan (private file)
        Route::get('batches/{batch:code}', [InstructorController::class, 'batch'])                    // Batches tab drawer
            ->where('batch', Batch::CODE_PATTERN)->withoutScopedBindings()->name('batch');   // any batch: the service checks they teach in it
        Route::patch('details/{section}', [InstructorDetailsController::class, 'update'])                  // Profile tab edit dialogs
            ->whereIn('section', ['personal', 'payment', 'identity', 'professional'])->name('details');
        Route::patch('approve', [InstructorController::class, 'approve'])->name('approve');
        Route::patch('reject', [InstructorController::class, 'reject'])->name('reject');
        Route::patch('suspend', [InstructorController::class, 'suspend'])->name('suspend');
        Route::patch('reactivate', [InstructorController::class, 'reactivate'])->name('reactivate');

        // Action tab: the login account
        Route::prefix('account')->name('account.')->group(function () {
            Route::patch('suspend', [InstructorActionController::class, 'suspend'])->name('suspend');
            Route::patch('reactivate', [InstructorActionController::class, 'reactivate'])->name('reactivate');
            Route::post('logout', [InstructorActionController::class, 'logout'])->name('logout');
            Route::post('force-logout', [InstructorActionController::class, 'forceLogout'])->name('force-logout');
            Route::put('password', [InstructorActionController::class, 'password'])->name('password');
        });
    });
});
