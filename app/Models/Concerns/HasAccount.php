<?php

namespace App\Models\Concerns;

use App\Enums\UserStatus;
use App\Models\UserDevice;
use App\Models\UserLoginInfo;
use App\Models\UserTypeDeviceLimit;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * Shared by Admin, Student, Affiliate and Instructor (Admin keeps its own avatarUrl()).
 * user_devices and user_login_infos use user_type + user_id,
 * where user_type is the morph alias: admin | student | instructor.
 */
trait HasAccount
{
    use HasApiTokens;

    public static function bootHasAccount(): void
    {
        static::creating(function ($user) {
            $user->public_id ??= (string) Str::ulid();
        });
    }

    public function devices(): MorphMany
    {
        return $this->morphMany(UserDevice::class, 'user', 'user_type', 'user_id');
    }

    public function loginInfos(): MorphMany
    {
        return $this->morphMany(UserLoginInfo::class, 'user', 'user_type', 'user_id');
    }

    public function userType(): string
    {
        return $this->getMorphClass();
    }

    public function deviceLimit(): int
    {
        return UserTypeDeviceLimit::limitFor($this->userType());
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** Link of the avatar image, or null when none is set (same rules as Admin::avatarUrl()). */
    public function avatarUrl(): ?string
    {
        if (! $this->avatar) {
            return null;
        }
        if (str_starts_with($this->avatar, 'http')) {
            return $this->avatar;
        }

        // host-relative (/storage/...), so it loads from whatever host serves the admin page
        $url = Storage::disk('public')->url($this->avatar);

        return parse_url($url, PHP_URL_PATH) ?: $url;
    }
}
