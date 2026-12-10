<?php

namespace App\Models;

use App\Enums\AffiliateStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The affiliate PROGRAM data of one affiliate account: created when the affiliate signs up (pending, until an
 * admin decides) or when an admin adds them (approved at once). People > Affiliates manages it.
 */
class AffiliateProfile extends Model
{
    protected $table = 'affiliate_profiles';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => AffiliateStatus::class,
            'ref_code_changed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** First word of the name + a random 3-digit suffix, e.g. "RAHIM482". The affiliate can change it later. */
    public static function newRefCode(string $name): string
    {
        $firstWord = trim(explode(' ', trim($name))[0] ?? '');
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $firstWord) ?: '');
        $base = $base !== '' ? substr($base, 0, 10) : 'AFF';

        do {
            $code = $base.random_int(100, 999);
        } while (static::where('ref_code', $code)->exists());

        return $code;
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', AffiliateStatus::Approved);
    }

    public function isApproved(): bool
    {
        return $this->status === AffiliateStatus::Approved;
    }
}
