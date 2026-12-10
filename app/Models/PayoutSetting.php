<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Commission and payout rules, one row per kind of earner: affiliate, instructor (seeded by the migration).
 * The admin keeps the rest of every sale: adminPercent(). A commission COPIES the percent at the time of
 * the sale (see AffiliateCommission), so changing a row never changes commissions already earned.
 */
class PayoutSetting extends Model
{
    public const AFFILIATE = 'affiliate';
    public const INSTRUCTOR = 'instructor';

    /** Used only if a row is missing (the seeding migration was rolled back). */
    private const DEFAULTS = [
        self::AFFILIATE => ['commission_percent' => 10],
        self::INSTRUCTOR => ['commission_percent' => 40],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'auto_approve' => 'boolean',
            'commission_percent' => 'decimal:2',
            'min_payout_amount' => 'decimal:2',
            'payout_methods' => 'array',
        ];
    }

    public static function forAffiliates(): self
    {
        return self::row(self::AFFILIATE);
    }

    public static function forInstructors(): self
    {
        return self::row(self::INSTRUCTOR);
    }

    /** What the admin keeps of a sale that has an affiliate: 100 - affiliate % - instructor %. */
    public static function adminPercent(): float
    {
        return max(0, round(100 - (float) self::forAffiliates()->commission_percent - (float) self::forInstructors()->commission_percent, 2));
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    private static function row(string $userType): self
    {
        return static::query()->firstOrCreate(['user_type' => $userType], self::DEFAULTS[$userType] + ['payout_methods' => ['mfs', 'bank']]);
    }
}
