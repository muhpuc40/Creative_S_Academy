<?php

namespace App\Http\Controllers\Admin\Batch;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\Payout\SettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Batch > Instructor fund tab: the admin shares the fund's ready money among the instructors (Settle). */
class InstructorFundController extends Controller
{
    public function __construct(private SettlementService $settlements) {}

    /** POST /batches/{batch}/settlements  shares[instructor id] = amount, note */
    public function store(Request $request, Batch $batch): RedirectResponse
    {
        $data = $request->validate([
            'shares' => ['required', 'array', 'min:1'],
            'shares.*' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'note' => ['required', 'string', 'max:255'],
        ], ['shares.required' => 'Enter an amount for at least one instructor.', 'note.required' => 'Write a note for this settlement.']);

        $settlement = $this->settlements->settle($request->user(), $batch, $data['shares'], $data['note']);

        return redirect()->to(route('admin.batches.show', $batch).'#fund')
            ->with('success', 'Tk '.number_format($total = (float) $settlement->total_amount, fmod($total, 1) ? 2 : 0).' shared among '.$settlement->earnings->count().' '.str('instructor')->plural($settlement->earnings->count()).'.');
    }
}
