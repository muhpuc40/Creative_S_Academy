<?php

namespace App\Models;

use App\Enums\AmountType;
use App\Enums\CommissionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The affiliate's share of one verified payment for one course (a full payment or one installment):
 * PaymentShareService makes it when the payment is verified. The rate is COPIED from payout_settings
 * (affiliate row) at that moment, so a later change never touches commissions already earned.
 * "available" with available_at in the future = on hold; after it = ready to be paid out.
 */
class AffiliateCommission extends Model
{
    protected $table = 'affiliate_commissions';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate_type' => AmountType::class,
            'status' => CommissionStatus::class,
            'rate_value' => 'decimal:2',
            'base_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'available_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function conversion(): BelongsTo
    {
        return $this->belongsTo(AffiliateConversion::class, 'affiliate_conversion_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(AffiliatePayout::class, 'affiliate_payout_id');
    }

    /** The due (full payment / installment) this was earned from. */
    public function installment(): BelongsTo
    {
        return $this->belongsTo(OrderItemInstallment::class, 'order_item_installment_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** How the status reads to people (affiliate panel and admin), worked out from the stored status and date. */
    public const DISPLAY_STATUSES = [
        'on_hold' => 'On hold',
        'ready' => 'Ready to pay',
        'requested' => 'Payout requested',
        'paid' => 'Paid',
    ];

    /** on_hold | ready | requested | paid (keys of DISPLAY_STATUSES). */
    public function displayStatus(): string
    {
        return match ($this->status) {
            CommissionStatus::Available => $this->available_at?->isFuture() ? 'on_hold' : 'ready',
            CommissionStatus::Requested => 'requested',
            CommissionStatus::Paid => 'paid',
        };
    }
}
