<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\Affiliate\CommissionRateController;
use App\Http\Controllers\Api\Affiliate\ShareController;
use App\Http\Controllers\Api\Affiliate\EarningController;
use App\Http\Controllers\Api\Affiliate\ReferralController;
use App\Http\Controllers\Api\AffiliateClickController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\ClassController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EnrollmentController;
use App\Http\Controllers\Api\Instructor\EarningController as InstructorEarningController;
use App\Http\Controllers\Api\LearnController;
use App\Http\Controllers\Api\LearningController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PushSubscriptionController;
use App\Http\Controllers\Api\StudentCertificateController;
use App\Http\Controllers\Api\StudentUploadController;
use App\Http\Controllers\Api\SupportTicketController;
use App\Http\Controllers\Api\SubmissionController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\ComboController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\PayoutController;
use App\Http\Controllers\Api\PopupController;
use App\Http\Controllers\Api\ProfileDetailsController;
use App\Http\Middleware\EnsureUserType;
use App\Http\Middleware\LockApiLoginChallenge;
use App\Http\Middleware\TrackDeviceActivity;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:120,1,public-api')->group(function () {

    Route::get('home', [HomeController::class, 'index']);
    Route::get('popups', [PopupController::class, 'index']);
    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('courses', [CourseController::class, 'index']);
    Route::get('courses/{course}', [CourseController::class, 'show']);
    Route::get('combos', [ComboController::class, 'index']);
    Route::get('combos/{combo}', [ComboController::class, 'show']); // slug
    Route::post('ref/{ref_code}/click', [AffiliateClickController::class, 'click']);
    Route::get('ref/attribution', [AffiliateClickController::class, 'attribution']);
    Route::get('payment-accounts', [PaymentController::class, 'accounts']);
    Route::get('certificates/{token}', [CertificateController::class, 'show'])->where('token', '[a-z0-9]{20}');
    Route::get('certificates/{token}/download', [CertificateController::class, 'download'])->where('token', '[a-z0-9]{20}')->name('api.certificates.download');
});


// Sign-up (student, affiliate or instructor): 1. register  2. login/send-code  3. login/verify
Route::post('v1/{type}/register', [AuthController::class, 'register'])
    ->where('type', 'student|affiliate|instructor')
    ->middleware('throttle:5,1,register');

// /api/v1/{admin|student|instructor|affiliate}/
Route::prefix('v1/{type}')->where(['type' => 'student|instructor|affiliate'])->group(function () {

    // Login: 1. password  2. send code  3. verify code
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('login/send-code', [AuthController::class, 'sendCode'])->middleware(['throttle:otp', LockApiLoginChallenge::class]);
    Route::post('login/verify', [AuthController::class, 'verify'])->middleware(['throttle:otp', LockApiLoginChallenge::class]);
    Route::post('password/reset/start', [PasswordResetController::class, 'start'])->middleware('throttle:password-reset');
    Route::post('password/reset/send-code', [PasswordResetController::class, 'sendCode'])->middleware('throttle:password-reset');
    Route::post('password/reset/verify-code', [PasswordResetController::class, 'verifyCode'])->middleware('throttle:password-reset');
    Route::post('password/reset/complete', [PasswordResetController::class, 'complete'])->middleware('throttle:password-reset');

    Route::middleware(['auth:sanctum', EnsureUserType::class, TrackDeviceActivity::class])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::get('devices', [DeviceController::class, 'index']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('profile', [AccountController::class, 'profile'])->middleware('throttle:20,1,account');
        Route::put('password', [AccountController::class, 'password'])->middleware('throttle:10,1,account-password');

        // the notification bell (the unread count comes with GET me)
        Route::get('notifications', [NotificationController::class, 'index'])
            ->middleware('throttle:60,1,notifications');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])
            ->middleware('throttle:30,1,notification-read');
        Route::post('notifications/{id}/read', [NotificationController::class, 'read'])
            ->whereUuid('id')->middleware('throttle:120,1,notification-read');

        // support tickets (their own only)
        Route::prefix('support')->middleware('throttle:60,1,support')->group(function () {
            Route::get('tickets', [SupportTicketController::class, 'index']);
            Route::post('tickets', [SupportTicketController::class, 'store']);   // at most 5 new tickets an hour (in the controller)
            Route::get('tickets/{ticketNo}', [SupportTicketController::class, 'show'])->where('ticketNo', 'TKT-[0-9]{4}-[0-9]{4,}');
            Route::post('tickets/{ticketNo}/replies', [SupportTicketController::class, 'reply'])->where('ticketNo', 'TKT-[0-9]{4}-[0-9]{4,}');
            Route::post('tickets/{ticketNo}/close', [SupportTicketController::class, 'close'])->where('ticketNo', 'TKT-[0-9]{4}-[0-9]{4,}');
            Route::get('attachments/{attachment}', [SupportTicketController::class, 'attachment'])->whereNumber('attachment');
        });
    });
});

// affiliate + instructor panels: Settings > Complete profile (their own details) and Payouts
Route::prefix('v1/{type}')->where(['type' => 'affiliate|instructor'])
    ->middleware(['auth:sanctum', EnsureUserType::class, TrackDeviceActivity::class])
    ->group(function () {
        Route::get('details', [ProfileDetailsController::class, 'show'])->middleware('throttle:60,1,details');
        Route::post('details', [ProfileDetailsController::class, 'update'])->middleware('throttle:20,1,details-save');
        Route::get('details/document', [ProfileDetailsController::class, 'document'])->middleware('throttle:30,1,details-document');
        Route::get('payouts', [PayoutController::class, 'index'])->middleware('throttle:60,1,payouts');
        Route::post('payouts', [PayoutController::class, 'store'])->middleware('throttle:10,1,payout-request');
        Route::post('payouts/{payout}/cancel', [PayoutController::class, 'cancel'])->whereNumber('payout')->middleware('throttle:10,1,payout-request');
    });

// affiliate panel
Route::prefix('v1/{type}')->where(['type' => 'affiliate'])
    ->middleware(['auth:sanctum', EnsureUserType::class, TrackDeviceActivity::class])
    ->group(function () {
        Route::get('commission-rate', [CommissionRateController::class, 'show']);
        Route::get('share', [ShareController::class, 'show'])->middleware('throttle:60,1,affiliate-share');
        Route::get('referrals', [ReferralController::class, 'index'])->middleware('throttle:60,1,affiliate-referrals');
        Route::get('earnings', [EarningController::class, 'index'])->middleware('throttle:60,1,affiliate-earnings');
        Route::get('earnings/{commission}', [EarningController::class, 'show'])->whereNumber('commission')->middleware('throttle:60,1,affiliate-earnings');
    });

// instructor panel (don't reuse a URI of the affiliate group above: the last one would replace the other)
Route::prefix('v1/{type}')->where(['type' => 'instructor'])
    ->middleware(['auth:sanctum', EnsureUserType::class, TrackDeviceActivity::class])
    ->group(function () {
        Route::get('batch-earnings', [InstructorEarningController::class, 'index'])->middleware('throttle:60,1,instructor-earnings');
    });

Route::prefix('v1/{type}')->where(['type' => 'student'])
    ->middleware(['auth:sanctum', EnsureUserType::class, TrackDeviceActivity::class])
    ->group(function () {
        Route::post('checkout/quote', [CheckoutController::class, 'quote'])
            ->middleware('throttle:30,1,checkout-quote');
        Route::post('checkout/order', [CheckoutController::class, 'store'])
            ->middleware('throttle:10,1,checkout-order');
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{orderNo}', [OrderController::class, 'show'])
            ->where('orderNo', '[A-Za-z0-9-]{1,30}');
        Route::post('payments', [PaymentController::class, 'store'])
            ->middleware('throttle:10,1,payment-submit');
        Route::get('payments', [PaymentController::class, 'index']);
        Route::get('dashboard', [DashboardController::class, 'index']);
        Route::get('certificates', [StudentCertificateController::class, 'index']);
        Route::get('enrollments', [EnrollmentController::class, 'index']);
        Route::post('enrollments/{enrollmentId}/renew', [EnrollmentController::class, 'renew'])
            ->where('enrollmentId', '[0-9]+')->middleware('throttle:10,1,enrollment-renew');
        Route::prefix('learn/{courseSlug}')->where(['courseSlug' => '[A-Za-z0-9_-]{1,200}'])
            ->group(function () {
                Route::get('/', [LearnController::class, 'overview']);
                Route::get('outline', [LearnController::class, 'outline']);
                Route::get('modules/{moduleId}', [LearnController::class, 'module'])
                    ->where('moduleId', '[0-9]+');
                Route::get('schedule', [LearnController::class, 'schedule']);
                Route::get('results', [LearnController::class, 'results']);
                Route::get('attendance', [LearnController::class, 'attendance']);
                Route::get('resources', [LearnController::class, 'resources']);
            });

        Route::post('classes/{classId}/join', [ClassController::class, 'join'])
            ->where('classId', '[0-9]+')->middleware('throttle:20,1,class-join');
        Route::get('classes/{classId}/recording', [ClassController::class, 'recording'])
            ->where('classId', '[0-9]+');
        Route::post('classes/{classId}/recording/complete', [ClassController::class, 'completeRecording'])
            ->where('classId', '[0-9]+')->middleware('throttle:30,1,recording-complete');
        Route::post('classes/{classId}/recording/position', [ClassController::class, 'recordingPosition'])
            ->where('classId', '[0-9]+')->middleware('throttle:2,1,recording-position');
        Route::get('items/{itemId}/play', [LearningController::class, 'play'])
            ->where('itemId', '[0-9]+')->middleware('throttle:60,1,item-play');
        Route::post('items/{itemId}/complete', [LearningController::class, 'complete'])
            ->where('itemId', '[0-9]+')->middleware('throttle:30,1,item-complete');
        Route::post('items/{itemId}/position', [LearningController::class, 'position'])
            ->where('itemId', '[0-9]+')->middleware('throttle:2,1,item-position');
        Route::get('items/{itemId}/resource', [LearningController::class, 'resource'])
            ->where('itemId', '[0-9]+')->middleware('throttle:60,1,item-resource');
        // a file for an assignment / exam, in pieces (chunkit); then hand it in below with its upload_id
        Route::post('uploads', [StudentUploadController::class, 'initiate'])
            ->middleware('throttle:20,1,upload-start');
        Route::post('uploads/{uploadId}/chunk', [StudentUploadController::class, 'chunk'])
            ->whereUuid('uploadId')->middleware('throttle:300,1,upload-chunk');
        Route::get('uploads/{uploadId}/status', [StudentUploadController::class, 'status'])
            ->whereUuid('uploadId')->middleware('throttle:120,1,upload-status');
        Route::post('uploads/{uploadId}/complete', [StudentUploadController::class, 'complete'])
            ->whereUuid('uploadId')->middleware('throttle:20,1,upload-complete');
        Route::get('assignments/{assignmentId}', [SubmissionController::class, 'assignment'])
            ->where('assignmentId', '[0-9]+');
        Route::post('assignments/{assignmentId}/submission', [SubmissionController::class, 'submitAssignment'])
            ->where('assignmentId', '[0-9]+')->middleware('throttle:10,1,assignment-submit');
        Route::get('exams/{examId}', [SubmissionController::class, 'exam'])
            ->where('examId', '[0-9]+');
        Route::post('exams/{examId}/answer', [SubmissionController::class, 'submitExam'])
            ->where('examId', '[0-9]+')->middleware('throttle:10,1,exam-submit');

        // browser notifications (the bell itself is in the shared group above)
        Route::get('push', [PushSubscriptionController::class, 'show']);
        Route::post('push/subscribe', [PushSubscriptionController::class, 'subscribe'])
            ->middleware('throttle:10,1,push-subscribe');
        Route::post('push/unsubscribe', [PushSubscriptionController::class, 'unsubscribe'])
            ->middleware('throttle:10,1,push-subscribe');
    });
