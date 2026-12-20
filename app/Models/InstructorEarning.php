<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One instructor's share of one settlement. Theirs at once ("available"), then "requested" in a payout
 * request and "paid" when the admin pays it. The class counts are a record of why they got it.
 */
class InstructorEarning extends Model
{
    protected $table = 'instructor_earnings';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => CommissionStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(InstructorSettlement::class, 'instructor_settlement_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_list_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(InstructorPayout::class, 'instructor_payout_id');
    }
}
