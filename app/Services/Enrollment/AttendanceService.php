<?php

namespace App\Services\Enrollment;

use App\Models\Admin;
use App\Models\BatchClassSchedule;
use App\Models\ClassAttendance;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;

/**
 * An admin setting a student's attendance at a live class (the Join link records it by itself).
 * The live item's progress follows the mark:
 *
 *   present / late   the item is completed (attended)
 *   excused          the item is excused (leaves the progress count), unless already completed another way
 *   absent           whatever attendance had set is taken back (watching the recording is kept)
 */
class AttendanceService
{
    public function __construct(private ProgressService $progress) {}

    /** Present, late and absent can only be marked once the class has started; excused any time. */
    public function canMark(BatchClassSchedule $class, string $status): bool
    {
        return $status === ClassAttendance::STATUS_EXCUSED || now()->gte($class->class_start_time);
    }

    public function mark(Enrollment $enrollment, BatchClassSchedule $class, string $status, Admin $admin): ClassAttendance
    {
        return DB::transaction(function () use ($enrollment, $class, $status, $admin) {
            // the same lock the Join link takes: a join and a mark can't cross
            Enrollment::whereKey($enrollment->id)->lockForUpdate()->first();

            $row = ClassAttendance::firstOrNew(['enrollment_id' => $enrollment->id, 'class_schedule_id' => $class->id]);
            $row->forceFill(['status' => $status, 'marked_by' => $admin->id])->save();

            $item = $class->item;
            if (in_array($status, [ClassAttendance::STATUS_PRESENT, ClassAttendance::STATUS_LATE], true)) {
                $this->progress->complete($enrollment, $item, 'attended');
            } else {
                $this->progress->clearAttendance($enrollment, $item);
                if ($status === ClassAttendance::STATUS_EXCUSED) {
                    $this->progress->excuse($enrollment, $item, $admin);
                }
            }

            return $row;
        });
    }
}
