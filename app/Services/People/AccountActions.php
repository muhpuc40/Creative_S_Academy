<?php

namespace App\Services\People;

use App\Enums\UserStatus;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\Instructor;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * What an admin can do to any account (People pages): suspend, reactivate, sign out, reset password.
 *
 *   logout()       signs out every device; known devices still skip the OTP at the next sign-in
 *   forceLogout()  signs out every device and forgets them, so every next sign-in needs an OTP
 */
class AccountActions
{
    public function suspend(Admin|Student|Instructor|Affiliate $user): void
    {
        DB::transaction(function () use ($user) {
            $user->update(['status' => UserStatus::Suspended]);
            $this->logout($user);
        });
    }

    public function reactivate(Admin|Student|Instructor|Affiliate $user): void
    {
        $user->update(['status' => UserStatus::Active]);
    }

    /** @return int devices signed out */
    public function logout(Admin|Student|Instructor|Affiliate $user): int
    {
        $devices = $user->devices()->active()->get();
        $devices->each->revoke();
        $user->tokens()->delete();   // any token without a device row

        return $devices->count();
    }

    /** @return int devices signed out */
    public function forceLogout(Admin|Student|Instructor|Affiliate $user): int
    {
        return DB::transaction(function () use ($user) {
            $count = $this->logout($user);
            $user->devices()->delete();

            return $count;
        });
    }

    /** New password, then signed out everywhere (open sessions used the old one). */
    public function resetPassword(Admin|Student|Instructor|Affiliate $user, string $password): void
    {
        DB::transaction(function () use ($user, $password) {
            $user->update(['password' => $password]);
            $this->logout($user);
        });
    }
}
