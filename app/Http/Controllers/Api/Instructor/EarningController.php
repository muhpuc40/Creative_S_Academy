<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Services\Payout\PayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/instructor/batch-earnings?page=1
 * Their share of each settlement of a batch's Instructor fund, newest first, with their classes counted that
 * day and the admin's settlement note. balance = the same numbers as the Payouts page. The total shared and
 * who shared it stay private. (Not called "earnings": the affiliate route has that URI, and Laravel would keep only one of the two.)
 */
class EarningController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(private PayoutService $payouts) {}

    public function index(Request $request, string $type): JsonResponse
    {
        /** @var Instructor $instructor */
        $instructor = $request->user();
        $mine = InstructorEarning::where('instructor_id', $instructor->id);
        $money = $this->payouts->summary($instructor);

        $rows = (clone $mine)
            ->with(['batch' => fn ($q) => $q->withTrashed()->with('course:id,title'), 'settlement:id,note'])
            ->latest()->latest('id')->paginate(self::PER_PAGE);

        return response()->json([
            'summary' => [
                'earned' => $money['earned'],
                'shares' => $rows->total(),
                'batches' => (clone $mine)->distinct()->count('batch_list_id'),
            ],
            'balance' => ['on_hold' => $money['on_hold'], 'available' => $money['available'], 'requested' => $money['requested'], 'paid' => $money['paid']],
            'data' => collect($rows->items())->map(fn (InstructorEarning $earning) => [
                'id' => $earning->id,
                'amount' => (float) $earning->amount,
                'live_count' => $earning->live_count,
                'recorded_count' => $earning->recorded_count,
                'batch' => ['name' => $earning->batch?->name, 'code' => $earning->batch?->code, 'course' => $earning->batch?->course?->title],
                'status' => $earning->displayStatus(),                      // on_hold | available
                'available_at' => $earning->available_at?->toIso8601String(),
                'note' => $earning->settlement?->note,
                'created_at' => $earning->created_at->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }
}
