<?php

namespace App\Services\Enrollment;

use App\Models\Admin;
use App\Models\BatchAssignment;
use App\Models\BatchExam;
use App\Models\Enrollment;
use App\Models\EnrollmentResult;
use App\Services\Notification\StudentNotifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Marking assignments and exams (admin side). No pass or fail: marks out of the work's total.
 *
 *   Grade     only a submitted answer; 0 to the total, with optional feedback. Can be changed.
 *             The student sees assignment marks once graded, exam marks once the result is published.
 *   Absent    exams only, once the exam has closed (end + grace): a result row with status absent
 *             for a student who sent no answer. Can be undone.
 */
class GradingService
{
    public function __construct(private SubmissionService $submissions, private StudentNotifier $notifier) {}

    public function grade(EnrollmentResult $result, float $marks, ?string $feedback, Admin $admin): EnrollmentResult
    {
        $work = $this->workOf($result);
        if ($result->submitted_at === null || !$work) {
            throw new InvalidArgumentException('Only a submitted answer can be graded.');
        }
        if ($marks < 0 || $marks > $work->total_marks) {
            throw new InvalidArgumentException("Marks must be between 0 and {$work->total_marks}.");
        }

        $wasGraded = $result->status === EnrollmentResult::STATUS_GRADED;
        $oldMarks = $wasGraded ? (float) $result->marks_obtained : null;

        $result->forceFill([
            'status' => EnrollmentResult::STATUS_GRADED,
            'marks_obtained' => round($marks, 2),
            'total_marks' => $work->total_marks,
            'feedback' => filled($feedback) ? trim($feedback) : null,
            'graded_by' => $admin->id,
            'graded_at' => now(),
        ])->save();

        // Tell the student when they can see it: assignment marks at once, exam marks once the
        // result is published (publishing tells everyone). Only new or changed marks, not feedback edits.
        $changed = !$wasGraded || abs($oldMarks - round($marks, 2)) > 0.001;
        if ($changed && $work instanceof BatchAssignment) {
            $this->notifier->assignmentGraded($result, $wasGraded);
        } elseif ($changed && $work instanceof BatchExam && $work->result_published_at !== null) {
            $this->notifier->examResult($result, $work, $wasGraded);
        }

        return $result;
    }

    /** Has the exam stopped taking answers? Absent can only be marked after that. */
    public function examClosed(BatchExam $exam): bool
    {
        return now()->gt($this->submissions->examClosesAt($exam));
    }

    /** @return EnrollmentResult|string the absent row, or why not: not_closed | submitted */
    public function markAbsent(Enrollment $enrollment, BatchExam $exam, Admin $admin): EnrollmentResult|string
    {
        if (!$this->examClosed($exam)) {
            return 'not_closed';
        }

        return DB::transaction(function () use ($enrollment, $exam, $admin) {
            $existing = EnrollmentResult::where('enrollment_id', $enrollment->id)->where('batchwise_exam_id', $exam->id)->lockForUpdate()->first();
            if ($existing?->submitted_at) {
                return 'submitted';
            }

            return $existing ?? EnrollmentResult::create($this->absentRow($enrollment->id, $exam, $admin));
        });
    }

    /** Every student of the batch with no answer for this (closed) exam. @return int how many were marked */
    public function markAllAbsent(BatchExam $exam, Admin $admin): int
    {
        if (!$this->examClosed($exam)) {
            return 0;
        }

        $marked = 0;
        Enrollment::where('batch_list_id', $exam->batch_list_id)
            ->whereDoesntHave('results', fn ($q) => $q->where('batchwise_exam_id', $exam->id))
            ->select('id')
            ->chunkById(500, function ($enrollments) use ($exam, $admin, &$marked) {
                $rows = $enrollments->map(fn (Enrollment $e) => $this->absentRow($e->id, $exam, $admin) + ['created_at' => now(), 'updated_at' => now()])->all();
                EnrollmentResult::insertOrIgnore($rows);   // the unique index skips anyone answered meanwhile
                $marked += count($rows);
            });

        return $marked;
    }

    public function undoAbsent(EnrollmentResult $result): void
    {
        if ($result->status === EnrollmentResult::STATUS_ABSENT && $result->submitted_at === null) {
            $result->delete();
        }
    }

    private function absentRow(int $enrollmentId, BatchExam $exam, Admin $admin): array
    {
        return [
            'enrollment_id' => $enrollmentId,
            'type' => EnrollmentResult::TYPE_EXAM,
            'batchwise_exam_id' => $exam->id,
            'course_module_items_id' => $exam->course_module_items_id,
            'status' => EnrollmentResult::STATUS_ABSENT,
            'total_marks' => $exam->total_marks,
            'graded_by' => $admin->id,
            'graded_at' => now(),
        ];
    }

    private function workOf(EnrollmentResult $result): BatchAssignment|BatchExam|null
    {
        return $result->type === EnrollmentResult::TYPE_EXAM ? $result->exam : $result->assignment;
    }
}
