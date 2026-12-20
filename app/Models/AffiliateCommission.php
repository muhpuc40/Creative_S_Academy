<?php

namespace App\Models;

use App\Enums\AmountType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The affiliate's share of one verified payment for one course (a full payment or one installment):
 * PaymentShareService makes it when the payment is verified. The rate is COPIED from payout_settings
 * (affiliate row) at that moment, so a later change never touches commissions already earned.
 * On hold until available_at, then available (it counts in their balance). Payouts don't touch the row:
 * PayoutService works out the balance from these and the payouts.
 */
class AffiliateCommission extends Model
{
    protected $table = 'affiliate_commissions';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate_type' => AmountType::class,
            'rate_value' => 'decimal:2',
            'base_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'available_at' => 'datetime',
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

    /** The due (full payment / installment) this was earned from. */
    public function installment(): BelongsTo
    {
        return $this->belongsTo(OrderItemInstallment::class, 'order_item_installment_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** How the status reads to people (affiliate panel and admin). */
    public const DISPLAY_STATUSES = [
        'on_hold' => 'On hold',
        'available' => 'Available',
    ];

    /** on_hold | available: on hold until available_at. */
    public function displayStatus(): string
    {
        return $this->available_at?->isFuture() ? 'on_hold' : 'available';
    }

    public function scopeAvailable($query)
    {
        return $query->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()));
    }

    public function scopeOnHold($query)
    {
        return $query->where('available_at', '>', now());
    }
}
