<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Models\Concerns\HasAccount;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Affiliate login account. Same shape and auth procedure as Student/Instructor/Admin
 * (register -> OTP -> login, device limits, Sanctum tokens via HasAccount).
 * Only login data lives here; the affiliate PROGRAM data (ref code, approval) and the Complete profile details
 * (address, work plan, promo links, identity, payment receiving) live on AffiliateProfile.
 */
class Affiliate extends Authenticatable
{
    use HasAccount, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'avatar', 'status', 'last_login_at',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(AffiliateProfile::class);
    }

    /** Whether Settings > Complete profile is filled in (the panel shows a banner until it is). */
    public function isProfileComplete(): bool
    {
        return (bool) $this->profile?->isComplete();
    }

    /** One per verified payment of a course they sold. */
    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(AffiliatePayout::class);
    }
}
