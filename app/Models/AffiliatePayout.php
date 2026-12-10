<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money sent to an affiliate for one or more "available" commissions.
 * requested -> approved -> paid (trx_id = reference of the money sent) | rejected.
 * Read-only for now (the Earnings page shows paid_at and trx_id); the payout flow comes later.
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
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class, 'affiliate_payout_id');
    }
}
