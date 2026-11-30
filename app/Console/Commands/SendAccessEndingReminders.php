<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use App\Services\Notification\StudentNotifier;
use Illuminate\Console\Command;

/**
 * "Course access ends soon": once per end date, when a course's videos, recordings and resources
 * lock within the next DAYS_BEFORE days. Scheduled daily (routes/console.php); a missed day is
 * caught up on the next run. A renewal or an admin extension moves the end, and the new end gets
 * its own reminder when it comes near.
 */
class SendAccessEndingReminders extends Command
{
    public const DAYS_BEFORE = 7;

    protected $signature = 'notifications:access-ending';

    protected $description = 'Tell students whose course access ends within '.self::DAYS_BEFORE.' days';

    public function handle(StudentNotifier $notifier): int
    {
        $sent = 0;

        Enrollment::whereNotNull('access_expires_at')
            ->whereBetween('access_expires_at', [now(), now()->addDays(self::DAYS_BEFORE)])
            ->where(fn ($q) => $q->whereNull('access_reminded_for')->orWhereColumn('access_reminded_for', '!=', 'access_expires_at'))
            ->chunkById(200, function ($enrollments) use ($notifier, &$sent) {
                foreach ($enrollments as $enrollment) {
                    $notifier->accessEnding($enrollment);
                    $enrollment->forceFill(['access_reminded_for' => $enrollment->access_expires_at])->save();
                    $sent++;
                }
            });

        $this->info("{$sent} reminder(s) sent.");

        return self::SUCCESS;
    }
}
