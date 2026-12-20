<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The instructors' share of one verified payment for one course, put into that batch's Instructor fund
 * (PaymentShareService). The admin settles the fund among the batch's instructors later. The rate is
 * COPIED from payout_settings (instructor row) when the payment is verified. It can be settled once
 * available_at has passed (payment verified + hold_days).
 */
class InstructorFundEntry extends Model
{
    protected $table = 'instructor_fund_entries';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate_percent' => 'decimal:2',
            'base_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'available_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_list_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function installment(): BelongsTo
    {
        return $this->belongsTo(OrderItemInstallment::class, 'order_item_installment_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** Past the hold: can be settled. */
    public function scopeReady(Builder $query): Builder
    {
        return $query->where('available_at', '<=', now());
    }

    /** Still on hold. */
    public function scopeOnHold(Builder $query): Builder
    {
        return $query->where('available_at', '>', now());
    }
}
