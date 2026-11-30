<?php

namespace App\Services\Enrollment;

use App\Models\Admin;
use App\Models\Enrollment;
use App\Models\EnrollmentAccessExtension;
use App\Services\Notification\StudentNotifier;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * An admin extending a student's access period by hand (videos, recordings and resources), kept in
 * enrolled_user_access_extensions. Counted like a paid renewal: from the current end, or from now
 * if access has already ended.
 */
class AccessExtensionService
{
    public function __construct(private StudentNotifier $notifier) {}

    /** Either $days, or $until (the new last day; access runs to the end of that day). */
    public function extend(Enrollment $enrollment, Admin $admin, ?int $days, ?CarbonInterface $until, string $reason): EnrollmentAccessExtension
    {
        return DB::transaction(function () use ($enrollment, $admin, $days, $until, $reason) {
            $enrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $previous = $enrollment->access_expires_at;
            if ($previous === null) {
                throw new InvalidArgumentException('This enrollment has no time limit.');
            }

            $from = $previous->isFuture() ? $previous->copy() : now();
            $new = $days !== null ? $from->copy()->addDays($days) : $until->copy()->endOfDay();
            if ($new->lte($from)) {
                throw new InvalidArgumentException('The new end must be after '.$from->format('d M Y, h:i A').'.');
            }

            $enrollment->forceFill(['access_expires_at' => $new])->save();
            $this->notifier->accessExtended($enrollment);

            return $enrollment->accessExtensions()->create([
                'extended_by' => $admin->id,
                'previous_expires_at' => $previous,
                'new_expires_at' => $new,
                'days_added' => (int) min(65535, ceil($from->diffInSeconds($new) / 86400)),
                'reason' => trim($reason),
            ]);
        });
    }
}
