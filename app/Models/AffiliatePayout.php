<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An affiliate's payout request: all their ready commissions at the time they asked.
 * requested -> paid (trx_id = reference of the money sent) | rejected (the money is theirs again).
 * PayoutService makes and decides them.
 */
class AffiliatePayout extends Model
{
    protected $table = 'affiliate_payouts';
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
    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class)->withTrashed();
    }

    /** The money this payout covers. */
    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class, 'affiliate_payout_id');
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
    public function owner(): Affiliate
    {
        return $this->affiliate;
    }
}
