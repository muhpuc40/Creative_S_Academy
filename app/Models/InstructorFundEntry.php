<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The instructors' share of one verified payment for one course, put into that batch's Instructor fund
 * (PaymentShareService). The admin settles the fund among the batch's instructors later. The rate is
 * COPIED from payout_settings (instructor row) when the payment is verified. It can be
 * settled at once; the hold starts when it is (InstructorEarning).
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
}
