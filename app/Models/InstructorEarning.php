<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One instructor's share of one settlement: theirs at once (it counts in their balance; payouts don't touch
 * the row). The class counts are a record of why they got it.
 */
class InstructorEarning extends Model
{
    protected $table = 'instructor_earnings';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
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
}
