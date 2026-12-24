<?php

namespace App\Services\Payout;

use App\Enums\ClassStatus;
use App\Enums\ItemType;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\BatchClassSchedule;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\InstructorFundEntry;
use App\Models\InstructorSettlement;
use App\Models\PayoutSetting;
use App\Services\Notification\PanelNotifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A batch's Instructor fund (Batch > Instructor fund tab): every verified payment of the batch adds the
 * instructors' % (PaymentShareService); the admin shares it among the instructors whenever they like, as
 * often as they like. Only money not shared yet can be shared. Each share is then on hold for the instructor
 * hold days of Payout Settings before the instructor can ask for it. The suggestion splits it
 * by classes taught: recorded classes already available (not cancelled) + live classes held.
 */
class SettlementService
{
    public function __construct(private PanelNotifier $notifier) {}

    /** The fund in numbers. ready = what can be shared now. */
    public function fund(Batch $batch): array
    {
        $entries = InstructorFundEntry::where('batch_list_id', $batch->id);
        $received = $this->sum((clone $entries)->sum('amount'));
        $settled = $this->sum(InstructorSettlement::where('batch_list_id', $batch->id)->sum('total_amount'));

        return [
            'received' => $received,
            'settled' => $settled,
            'on_hold' => $this->sum(InstructorEarning::where('batch_list_id', $batch->id)->onHold()->sum('amount')),   // part of settled
            'ready' => max(0.0, round($received - $settled, 2)),
            'payments' => (clone $entries)->count(),
        ];
    }

    /**
     * Who taught in this batch so far: instructor id => [instructor, recorded, live, classes].
     * Recorded: available already (start time passed), not cancelled. Live: held.
     *
     * @return Collection<int, array{instructor: Instructor, recorded: int, live: int, classes: int}>
     */
    public function classCounts(Batch $batch): Collection
    {
        $rows = BatchClassSchedule::query()
            ->where('batch_list_id', $batch->id)
            ->join('course_module_items as item', 'item.id', '=', 'batchwise_class_schedule.course_module_items_id')
            ->where(fn ($q) => $q
                ->where(fn ($r) => $r->where('item.item_type', ItemType::Recorded->value)
                    ->where('batchwise_class_schedule.status', '!=', ClassStatus::Cancelled->value)
                    ->where('batchwise_class_schedule.class_start_time', '<=', now()))
                ->orWhere(fn ($l) => $l->where('item.item_type', ItemType::Live->value)
                    ->where('batchwise_class_schedule.status', ClassStatus::Held->value)))
            ->groupBy('batchwise_class_schedule.instructor_id', 'item.item_type')
            ->selectRaw('batchwise_class_schedule.instructor_id as instructor_id, item.item_type as type, count(*) as total')
            ->get();

        $instructors = Instructor::withTrashed()->whereIn('id', $rows->pluck('instructor_id')->unique())->get(['id', 'name', 'deleted_at'])->keyBy('id');

        return $rows->groupBy('instructor_id')
            ->filter(fn ($group, $id) => $instructors->has($id))
            ->map(function ($group, $id) use ($instructors) {
                $recorded = (int) $group->firstWhere('type', ItemType::Recorded->value)?->total;
                $live = (int) $group->firstWhere('type', ItemType::Live->value)?->total;

                return ['instructor' => $instructors[$id], 'recorded' => $recorded, 'live' => $live, 'classes' => $recorded + $live];
            })
            ->sortByDesc('classes');
    }

    /**
     * The Settle suggestion: $amount split by classes taught, in whole cents (left-over cents go to the
     * biggest remainders), so the parts add up to exactly $amount. instructor id => amount. A deleted
     * instructor's classes still show in the list but get no share (they can't be settled any more).
     *
     * @param  Collection<int, array{instructor: Instructor, classes: int}>  $counts
     * @return array<int, float>
     */
    public function suggest(float $amount, Collection $counts): array
    {
        $counts = $counts->reject(fn ($row) => $row['instructor']->trashed());
        $classes = $counts->sum('classes');
        $cents = (int) round($amount * 100);
        if ($classes <= 0 || $cents <= 0) {
            return $counts->map(fn () => 0.0)->all();
        }

        $exact = $counts->map(fn ($row) => $cents * $row['classes'] / $classes);
        $floors = $exact->map(fn ($part) => (int) floor($part));
        $extra = $exact->map(fn ($part, $id) => $part - $floors[$id])->sortDesc()->keys()->take($cents - $floors->sum());

        return $floors->map(fn ($floor, $id) => round(($floor + ($extra->contains($id) ? 1 : 0)) / 100, 2))->all();
    }

    /**
     * Shares money of the fund: instructor id => amount (0 or empty = nothing for them). Only instructors who
     * taught in this batch, a note is a must, and the total can't be more than the ready money. Each
     * instructor's part waits its hold days (0 = in their balance at once) and they are told.
     */
    public function settle(Admin $admin, Batch $batch, array $shares, string $note): InstructorSettlement
    {
        if (blank($note)) {
            throw ValidationException::withMessages(['note' => 'Write a note for this settlement.']);
        }

        $shares = collect($shares)
            ->map(fn ($amount) => round((float) $amount, 2))
            ->filter(fn ($amount) => $amount > 0);

        if ($shares->isEmpty()) {
            throw ValidationException::withMessages(['shares' => 'Enter an amount for at least one instructor.']);
        }

        $settlement = DB::transaction(function () use ($admin, $batch, $shares, $note) {
            // one settlement at a time per batch, so two admins can't share the same money
            Batch::whereKey($batch->id)->lockForUpdate()->first();

            $ready = $this->fund($batch)['ready'];
            $total = round($shares->sum(), 2);
            if ($total > $ready + 0.001) {
                throw ValidationException::withMessages(['shares' => 'That is Tk '.number_format($total, 2).', but only Tk '.number_format($ready, 2).' is ready to share.']);
            }

            $counts = $this->classCounts($batch)->reject(fn ($row) => $row['instructor']->trashed());
            if ($shares->keys()->diff($counts->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['shares' => 'Only instructors who taught in this batch can get a share.']);
            }

            $settlement = InstructorSettlement::create([
                'batch_list_id' => $batch->id,
                'total_amount' => $total,
                'note' => trim($note),
                'settled_by' => $admin->id,
            ]);

            // copied now: changing the setting later never moves this date
            $availableAt = now()->addDays((int) PayoutSetting::forInstructors()->hold_days);
            foreach ($shares as $instructorId => $amount) {
                $settlement->earnings()->create([
                    'instructor_id' => $instructorId,
                    'batch_list_id' => $batch->id,
                    'amount' => $amount,
                    'recorded_count' => $counts[$instructorId]['recorded'] ?? 0,
                    'live_count' => $counts[$instructorId]['live'] ?? 0,
                    'available_at' => $availableAt,
                ]);
            }

            return $settlement;
        });

        $settlement->load('earnings.instructor');
        foreach ($settlement->earnings as $earning) {
            if ($earning->instructor) {
                $this->notifier->earningAdded($earning->instructor, $earning, $batch);
            }
        }

        return $settlement;
    }

    private function sum(mixed $value): float
    {
        return round((float) $value, 2);
    }
}
