<?php

namespace App\Http\Controllers\Admin\Course\Concerns;

use App\Models\Course;
use Illuminate\Http\RedirectResponse;

trait ManagesCourse
{
    /** Back to the course page (found by slug), on the right tab, with a message. */
    protected function toCourse(Course|int $course, string $tab, string $message, string $type = 'success'): RedirectResponse
    {
        $slug = $course instanceof Course ? $course->slug : Course::withTrashed()->whereKey($course)->value('slug');

        return redirect(route('admin.courses.show', $slug).'#'.$tab)->with($type, $message);
    }

    /** Next free sort_order in a list (last + 1). */
    protected function nextOrder($query, string $column = 'sort_order'): int
    {
        // reorder(): a relation's own ORDER BY is not allowed together with max() on MySQL
        return (int) $query->reorder()->max($column) + 1;
    }

    /** True when one of these module items is already used by a batch (class, exam or assignment). */
    protected function usedInBatch($itemIds): bool
    {
        foreach ([\App\Models\BatchClassSchedule::class, \App\Models\BatchExam::class, \App\Models\BatchAssignment::class] as $model) {
            if ($model::withTrashed()->whereIn('course_module_items_id', $itemIds)->exists()) {
                return true;
            }
        }

        return false;
    }
}
