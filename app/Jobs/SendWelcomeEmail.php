<?php

namespace App\Jobs;

use App\Enums\MessageChannel;
use App\Models\Affiliate;
use App\Models\Instructor;
use App\Models\Student;
use App\Services\Messaging\MessageService;
use App\Support\Mask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The welcome email, one template per kind of user:
 * resources/views/messages/welcome-{student|affiliate|instructor}/email.blade.php.
 * Students get it at sign-up; affiliates and instructors once they are approved (WelcomeService).
 * Goes to the account's email at sending time; an account deleted, or no longer approved, by then gets nothing.
 */
class SendWelcomeEmail implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 120;

    /** $userType: student | affiliate | instructor. $byAdmin: an admin added the account (the email says how to set a password). */
    public function __construct(public string $userType, public int $userId, public bool $byAdmin = false) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(MessageService $messages): void
    {
        $user = match ($this->userType) {
            'student' => Student::find($this->userId),
            'affiliate' => Affiliate::find($this->userId),
            'instructor' => Instructor::find($this->userId),
            default => null,
        };
        if (!$user || blank($user->email)) {
            return;
        }

        $app = config('app.name');
        $data = ['name' => $user->name];

        if ($user instanceof Student) {
            $subject = "Welcome to {$app}";
            $data += [
                'byAdmin' => $this->byAdmin,
                'email' => $user->email,
                'phone' => $user->phone ? Mask::phone($user->phone) : null, // masked: someone who verified by SMS may have mistyped this email
                'coursesUrl' => config('sites.website').'/courses',
                'forgotUrl' => config('sites.website').'/forgot-password',
            ];
        } elseif ($user instanceof Affiliate) {
            if (!$user->profile?->isApproved()) {
                return;
            }
            $subject = "Welcome to the {$app} affiliate program";
            $data += ['byAdmin' => $this->byAdmin, 'panelUrl' => config('sites.affiliate'), 'forgotUrl' => config('sites.affiliate').'/forgot-password'];
        } else {
            if (!$user->isApproved()) {
                return;
            }
            $subject = "Welcome to {$app}: your instructor account is approved";
            $data += ['byAdmin' => $this->byAdmin, 'settingsUrl' => config('sites.instructor').'/settings', 'forgotUrl' => config('sites.instructor').'/forgot-password'];
        }

        $messages->send(MessageChannel::Email, $user->email, "welcome-{$this->userType}", $data, $subject);
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('app_file')->error('Welcome email not sent', [
            'user_type' => $this->userType,
            'user_id' => $this->userId,
            'error' => $exception->getMessage(),
        ]);
    }
}
