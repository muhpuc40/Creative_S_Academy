<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\UserStatus;
use App\Models\Concerns\HasAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Instructor extends Authenticatable
{
    use HasAccount, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'avatar', 'designation', 'bio',
        'status', 'approval_status', 'approved_by', 'approved_at', 'last_login_at',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'approval_status' => ApprovalStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    /** Only approved instructors can be given batches and classes. */
    public function scopeApproved(Builder $query): void
    {
        $query->where('approval_status', ApprovalStatus::Approved);
    }

    public function isApproved(): bool
    {
        return $this->approval_status === ApprovalStatus::Approved;
    }

    /** The admin who approved or rejected the sign-up. */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    /** The Complete profile details (address, professional info, identity, payment). None until they first save it. */
    public function profile(): HasOne
    {
        return $this->hasOne(InstructorProfile::class);
    }

    /** Whether Settings > Complete profile is filled in (designation lives here, the rest on InstructorProfile). */
    public function isProfileComplete(): bool
    {
        return filled($this->designation) && (bool) $this->profile?->isComplete();
    }

    /** Their shares of settlements (Instructor funds of their batches). */
    public function earnings(): HasMany
    {
        return $this->hasMany(InstructorEarning::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(InstructorPayout::class);
    }
}
