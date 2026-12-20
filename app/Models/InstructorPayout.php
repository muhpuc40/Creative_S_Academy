<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An instructor's payout request: all their available earnings at the time they asked.
 * requested -> paid (trx_id = reference of the money sent) | rejected (the money is theirs again).
 * PayoutService makes and decides them.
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
        ];
    }

    /** Deleted accounts too: an open request can still be paid or rejected. */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class)->withTrashed();
    }

    /** The money this payout covers. */
    public function earnings(): HasMany
    {
        return $this->hasMany(InstructorEarning::class, 'instructor_payout_id');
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
