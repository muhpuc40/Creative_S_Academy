<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An instructor's payout request: an amount of their available balance (a multiple of 100).
 * requested -> paid (trx_id = reference of the money sent) | rejected | cancelled (by them, while it waits);
 * rejected/cancelled money is back in their balance. PayoutService makes and decides them.
 */
class InstructorPayout extends Model
{
    protected $table = 'instructor_payouts';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PayoutStatus::class,
            'requested_at' => 'datetime',
            'paid_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Deleted accounts too: an open request can still be paid or rejected. */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class)->withTrashed();
    }


    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'paid_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'rejected_by');
    }

    /** The affiliate or instructor who asked. */
    public function owner(): Instructor
    {
        return $this->instructor;
    }
}
