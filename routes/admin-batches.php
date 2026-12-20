<?php

// Loaded from routes/web.php INSIDE the admin group (login + active admin required).

use App\Http\Controllers\Admin\Batch\AttendanceController;
use App\Http\Controllers\Admin\Batch\BatchAssignmentController;
use App\Http\Controllers\Admin\Batch\BatchClassController;
use App\Http\Controllers\Admin\Batch\BatchController;
use App\Http\Controllers\Admin\Batch\BatchExamController;
use App\Http\Controllers\Admin\Batch\CertificateController;
use App\Http\Controllers\Admin\Batch\EnrollmentController;
use App\Http\Controllers\Admin\Batch\InstructorFundController;
use App\Http\Controllers\Admin\Batch\SubmissionController;
use App\Models\Batch;
use App\Models\Certificate;
use Illuminate\Support\Facades\Route;

// Batch: list, create, details, edit, delete. Batch pages are found by code (/batches/WEB-12).
Route::get('batches', [BatchController::class, 'index'])->name('admin.batches.index');
Route::get('batches/create', [BatchController::class, 'create'])->name('admin.batches.create');
Route::post('batches', [BatchController::class, 'store'])->name('admin.batches.store');
Route::get('batches/{batch:code}', [BatchController::class, 'show'])->where('batch', Batch::CODE_PATTERN)->name('admin.batches.show');
Route::get('batches/{batch:code}/edit', [BatchController::class, 'edit'])->where('batch', Batch::CODE_PATTERN)->name('admin.batches.edit');
Route::put('batches/{batch:code}', [BatchController::class, 'update'])->where('batch', Batch::CODE_PATTERN)->name('admin.batches.update');
Route::delete('batches/{batch:code}', [BatchController::class, 'destroy'])->where('batch', Batch::CODE_PATTERN)->name('admin.batches.destroy');

// Everything inside a batch (managed from the details page)
Route::post('batches/{batch:code}/settlements', [InstructorFundController::class, 'store'])->where('batch', Batch::CODE_PATTERN)->name('admin.batch-settlements.store'); // Instructor fund tab: Settle
Route::post('batches/{batch:code}/classes', [BatchClassController::class, 'store'])->where('batch', Batch::CODE_PATTERN)->name('admin.batch-classes.store');
Route::put('batch-classes/{schedule}', [BatchClassController::class, 'update'])->whereNumber('schedule')->name('admin.batch-classes.update');
Route::patch('batch-classes/{schedule}/held', [BatchClassController::class, 'held'])->whereNumber('schedule')->name('admin.batch-classes.held');
Route::delete('batch-classes/{schedule}', [BatchClassController::class, 'destroy'])->whereNumber('schedule')->name('admin.batch-classes.destroy');

Route::post('batches/{batch:code}/exams', [BatchExamController::class, 'store'])->where('batch', Batch::CODE_PATTERN)->name('admin.batch-exams.store');
Route::put('batch-exams/{exam}', [BatchExamController::class, 'update'])->whereNumber('exam')->name('admin.batch-exams.update');
Route::patch('batch-exams/{exam}/result', [BatchExamController::class, 'result'])->whereNumber('exam')->name('admin.batch-exams.result');
Route::delete('batch-exams/{exam}', [BatchExamController::class, 'destroy'])->whereNumber('exam')->name('admin.batch-exams.destroy');
Route::get('batch-exams/{exam}/paper', [BatchExamController::class, 'paper'])->whereNumber('exam')->name('admin.batch-exams.paper'); // private file, admins only

Route::post('batches/{batch:code}/assignments', [BatchAssignmentController::class, 'store'])->where('batch', Batch::CODE_PATTERN)->name('admin.batch-assignments.store');
Route::put('batch-assignments/{assignment}', [BatchAssignmentController::class, 'update'])->whereNumber('assignment')->name('admin.batch-assignments.update');
Route::delete('batch-assignments/{assignment}', [BatchAssignmentController::class, 'destroy'])->whereNumber('assignment')->name('admin.batch-assignments.destroy');
Route::get('batch-assignments/{assignment}/file', [BatchAssignmentController::class, 'file'])->whereNumber('assignment')->name('admin.batch-assignments.file'); // private file, admins only

// Marking: assignment submissions and exam answers (one page design for both)
Route::get('batch-assignments/{assignment}/submissions', [SubmissionController::class, 'assignment'])->whereNumber('assignment')->name('admin.batch-assignments.submissions');
Route::get('batch-exams/{exam}/answers', [SubmissionController::class, 'exam'])->whereNumber('exam')->name('admin.batch-exams.answers');
Route::patch('results/{result}/grade', [SubmissionController::class, 'grade'])->whereNumber('result')->name('admin.results.grade');
Route::get('results/{result}/file', [SubmissionController::class, 'file'])->whereNumber('result')->name('admin.results.file'); // private file, admins only
Route::post('batch-exams/{exam}/absent/{enrollment}', [SubmissionController::class, 'absent'])->whereNumber(['exam', 'enrollment'])->name('admin.batch-exams.absent');
Route::post('batch-exams/{exam}/absent-all', [SubmissionController::class, 'absentAll'])->whereNumber('exam')->name('admin.batch-exams.absent-all');
Route::delete('results/{result}/absent', [SubmissionController::class, 'undoAbsent'])->whereNumber('result')->name('admin.results.absent.destroy');

// Live class attendance
Route::get('batch-classes/{schedule}/attendance', [AttendanceController::class, 'show'])->whereNumber('schedule')->name('admin.batch-classes.attendance');
Route::put('batch-classes/{schedule}/attendance/{enrollment}', [AttendanceController::class, 'mark'])->whereNumber(['schedule', 'enrollment'])->name('admin.batch-classes.attendance.mark');

// One student in one batch: progress, excuse, results, attendance, access
Route::get('enrollments/{enrollment}', [EnrollmentController::class, 'show'])->whereNumber('enrollment')->name('admin.enrollments.show');
Route::post('enrollments/{enrollment}/extend', [EnrollmentController::class, 'extend'])->whereNumber('enrollment')->name('admin.enrollments.extend');
Route::post('enrollments/{enrollment}/items/{item}/excuse', [EnrollmentController::class, 'excuse'])->whereNumber(['enrollment', 'item'])->name('admin.enrollments.excuse');
Route::delete('enrollments/{enrollment}/items/{item}/excuse', [EnrollmentController::class, 'unexcuse'])->whereNumber(['enrollment', 'item'])->name('admin.enrollments.unexcuse');

// Certificates of completion (issued on their own): list, one certificate (by its number, e.g. CSA-2612-0001), resend, fix the name, reject / restore
Route::get('certificates', [CertificateController::class, 'index'])->name('admin.certificates.index');
Route::get('certificates/{certificate:certificate_no}', [CertificateController::class, 'show'])->where('certificate', Certificate::NUMBER_PREFIX.'-[0-9]{4}-[0-9]{4,}')->name('admin.certificates.show');
Route::post('certificates/{certificate}/resend', [CertificateController::class, 'resend'])->whereNumber('certificate')->name('admin.certificates.resend');
Route::patch('certificates/{certificate}/name', [CertificateController::class, 'rename'])->whereNumber('certificate')->name('admin.certificates.rename');
Route::post('certificates/{certificate}/reject', [CertificateController::class, 'reject'])->whereNumber('certificate')->name('admin.certificates.reject');
Route::delete('certificates/{certificate}/reject', [CertificateController::class, 'restore'])->whereNumber('certificate')->name('admin.certificates.restore');
