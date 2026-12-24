<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One instructor's share of one settlement: on hold until available_at (settled + hold_days), then in their
 * balance. Payouts don't touch the row. The class counts are a record of why they got it.
 */
class InstructorEarning extends Model
{
    protected $table = 'instructor_earnings';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'available_at' => 'datetime',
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

    /** on_hold | available (the words: AffiliateCommission::DISPLAY_STATUSES) */
    public function displayStatus(): string
    {
        return $this->available_at?->isFuture() ? 'on_hold' : 'available';
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()));
    }

    public function scopeOnHold(Builder $query): Builder
    {
        return $query->where('available_at', '>', now());
    }
}
