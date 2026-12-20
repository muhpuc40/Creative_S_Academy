<?php

namespace App\Http\Controllers\Admin\Batch;

use App\Enums\ClassStatus;
use App\Enums\ItemType;
use App\Enums\LivePlatform;
use App\Http\Controllers\Admin\Batch\Concerns\ManagesBatch;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\BatchClassSchedule;
use App\Models\BatchLiveClassInfo;
use App\Models\CourseModuleItem;
use App\Services\Notification\StudentNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Classes of a batch. A LIVE class also has a row in batchwise_live_class_info
 * (platform, link, was it held, recording). A recorded class has none.
 */
class BatchClassController extends Controller
{
    use ManagesBatch;

    public function __construct(private StudentNotifier $notifier) {}

    /** A new upcoming live class is announced to the batch's students. */
    public function store(Request $request, Batch $batch): RedirectResponse
    {
        $data = $this->validated($request, $batch);

        $schedule = $batch->classes()->create($this->classData($data, $batch));
        $this->syncLiveInfo($schedule, $data);

        if ($this->isOn($schedule) && StudentNotifier::upcomingLive($schedule)) {
            $this->notifier->classAdded($schedule);
        }

        return $this->toBatch($batch, 'classes', 'Class added.');
    }

    /**
     * Students of the batch hear about an upcoming live class being cancelled, moved to another
     * time, or switched back on. Other edits (link, instructor, duration) send nothing.
     */
    public function update(Request $request, BatchClassSchedule $schedule): RedirectResponse
    {
        $batch = $schedule->batch;
        $data = $this->validated($request, $batch);
        $wasOn = $this->isOn($schedule);
        $wasAt = $schedule->class_start_time->copy();

        $schedule->update($this->classData($data, $batch));
        $this->syncLiveInfo($schedule, $data);

        $schedule->load('item');
        if (StudentNotifier::upcomingLive($schedule)) {
            $isOn = $this->isOn($schedule);
            if ($wasOn && !$isOn && $schedule->status === ClassStatus::Cancelled) {
                $this->notifier->classCancelled($schedule);
            } elseif (!$wasOn && $isOn) {
                $this->notifier->classAdded($schedule);
            } elseif ($isOn && !$schedule->class_start_time->equalTo($wasAt)) {
                $this->notifier->classChanged($schedule, $wasAt);
            }
        }

        return $this->toBatch($batch, 'classes', 'Class updated.');
    }

    /** One click: mark the class as held (or undo it). */
    public function held(BatchClassSchedule $schedule): RedirectResponse
    {
        $held = $schedule->status !== ClassStatus::Held;

        $schedule->update(['status' => $held ? ClassStatus::Held : ClassStatus::Scheduled]);
        $schedule->liveInfo()->update(['is_started' => $held]);

        return $this->toBatch($schedule->batch_list_id, 'classes', $held ? 'Class marked as held.' : 'Class set back to scheduled.');
    }

    /** Deleting an upcoming live class students were told about tells them it is cancelled. */
    public function destroy(BatchClassSchedule $schedule): RedirectResponse
    {
        $batchId = $schedule->batch_list_id;
        if ($this->isOn($schedule) && StudentNotifier::upcomingLive($schedule)) {
            $this->notifier->classCancelled($schedule);
        }

        $schedule->liveInfo()->delete();   // soft delete (the database cascade does not run for soft deletes)
        $schedule->delete();

        return $this->toBatch($batchId, 'classes', 'Class deleted.');
    }

    /** Will the class take place (scheduled or rescheduled, not cancelled or already held)? */
    private function isOn(BatchClassSchedule $schedule): bool
    {
        return in_array($schedule->status, [ClassStatus::Scheduled, ClassStatus::Rescheduled], true);
    }

    private function validated(Request $request, Batch $batch): array
    {
        return $request->validate([
            'course_module_items_id' => ['required', 'integer', Rule::exists('course_module_items', 'id')->where(
                fn ($q) => $q->whereIn('item_type', [ItemType::Live->value, ItemType::Recorded->value])
                    ->whereIn('course_modules_id', $this->moduleIds($batch))
            )],
            'class_start_time' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'instructor_id' => ['required', 'integer', Rule::exists('instructors', 'id')->whereNull('deleted_at')->where('approval_status', 'approved')],
            'status' => ['required', Rule::enum(ClassStatus::class)],
            'platform' => ['nullable', Rule::enum(LivePlatform::class)],
            'meeting_url' => ['nullable', 'url', 'max:2048'],
            'recording_content_id' => ['nullable', 'integer', 'exists:course_content,id'],
        ], [
            'course_module_items_id.exists' => 'Choose a live or recorded class of this batch\'s course.',
            'instructor_id.required' => 'Choose who teaches this class.',
        ]);
    }

    private function classData(array $data, Batch $batch): array
    {
        return [
            'course_module_items_id' => $data['course_module_items_id'],
            'class_start_time' => $data['class_start_time'],
            'duration_minutes' => $data['duration_minutes'],
            'instructor_id' => $data['instructor_id'],
            'status' => $data['status'],
        ];
    }

    private function syncLiveInfo(BatchClassSchedule $schedule, array $data): void
    {
        $isLive = CourseModuleItem::find($schedule->course_module_items_id)?->item_type === ItemType::Live;

        if (! $isLive) {
            $schedule->liveInfo()->delete();   // a recorded class has no live link

            return;
        }

        $info = BatchLiveClassInfo::withTrashed()->firstOrNew(['class_schedule_id' => $schedule->id]);

        if ($info->trashed()) {
            $info->restore();
        }

        $info->fill([
            'batch_list_id' => $schedule->batch_list_id,
            'platform' => $data['platform'] ?? LivePlatform::Meet->value,
            'meeting_url' => $data['meeting_url'] ?? null,
            'recording_content_id' => $data['recording_content_id'] ?? null,
            'is_started' => $data['status'] === ClassStatus::Held->value,
        ])->save();
    }
}
