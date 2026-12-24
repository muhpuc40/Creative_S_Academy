<?php

namespace App\Services\Payout;

use App\Enums\PayoutStatus;
use App\Jobs\SendPayoutUpdate;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\InstructorPayout;
use App\Models\InstructorProfile;
use App\Models\PayoutSetting;
use App\Services\Notification\PanelNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payouts, the same for affiliates and instructors. A balance, worked out each time:
 *   earned money: affiliate_commissions (each on hold until available_at) / instructor_earnings (theirs at once)
 *   available balance = earned money past the hold - payouts requested or paid
 * (a rejected or cancelled payout is simply out of that sum, so its money is back in the balance).
 *   - request(): an amount of the balance, a multiple of 100 and at least the minimum payout of Payout
 *     Settings, when their payment details are filled in and no other request is open;
 *   - cancel(): they take back their open request;
 *   - pay(): the admin sent the money (with its reference); reject(): with a reason. They get a bell
 *     notification and an email either way.
 * Where to send the money is read from their profile when the admin pays.
 */
class PayoutService
{
    /** A payout is always a round amount: a multiple of this. */
    public const STEP = 100;

    /** Why a request can't be made (summary()['reason']). */
    public const OPEN_REQUEST = 'open_request';
    public const NO_DETAILS = 'no_payment_details';
    public const BELOW_MINIMUM = 'below_minimum';

    public function __construct(private PanelNotifier $notifier) {}

    /** Their money in numbers and whether they can ask now. */
    public function summary(Affiliate|Instructor $user): array
    {
        $settings = $this->settings($user);
        $available = $this->available($user);
        $open = $this->openRequest($user);
        $reason = $this->reason($user, $available, $open !== null);

        return [
            'earned' => $this->sum($this->rows($user)),
            'on_hold' => $user instanceof Affiliate ? $this->sum($this->rows($user)->onHold()) : 0.0,
            'available' => $available,
            'requested' => $this->sum($this->payouts($user)->where('status', PayoutStatus::Requested)),
            'paid' => $this->sum($this->payouts($user)->where('status', PayoutStatus::Paid)),
            'minimum' => $this->minimum($user),
            'step' => self::STEP,
            'max_request' => $this->round($available),          // the most they can ask for now
            'payout_day' => (int) $settings->payout_day,
            'open_request' => $open?->id,
            'can_request' => $reason === null,
            'reason' => $reason,
        ];
    }

    /** They ask for $amount of their balance. */
    public function request(Affiliate|Instructor $user, mixed $amount): AffiliatePayout|InstructorPayout
    {
        return DB::transaction(function () use ($user, $amount) {
            // one request at a time: lock the account row so two clicks can't both pass the checks
            $user::query()->whereKey($user->id)->lockForUpdate()->first();

            $available = $this->available($user);
            if ($why = $this->reason($user, $available, $this->openRequest($user) !== null)) {
                throw ValidationException::withMessages(['amount' => $this->message($why, $user)]);
            }
            $amount = $this->checkAmount($user, $amount, $available);

            return $this->payouts($user)->create([
                'amount' => $amount,
                'status' => PayoutStatus::Requested,
                'requested_at' => now(),
            ]);
        });
    }

    /** They take back their open request: the money is back in their balance. */
    public function cancel(Affiliate|Instructor $user, int $payoutId): AffiliatePayout|InstructorPayout
    {
        return DB::transaction(function () use ($user, $payoutId) {
            $payout = $this->payouts($user)->whereKey($payoutId)->lockForUpdate()->firstOrFail();
            $this->mustBeOpen($payout);
            $payout->update(['status' => PayoutStatus::Cancelled, 'cancelled_at' => now()]);

            return $payout;
        });
    }

    /** The admin sent the money. Keeps a copy of the account it went to. */
    public function pay(Admin $admin, AffiliatePayout|InstructorPayout $payout, string $trxId, ?string $note = null): AffiliatePayout|InstructorPayout
    {
        return DB::transaction(function () use ($admin, $payout, $trxId, $note) {
            $payout = $payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            $this->mustBeOpen($payout);

            $payout->update([
                'status' => PayoutStatus::Paid,
                'paid_by' => $admin->id,
                'paid_at' => now(),
                'trx_id' => trim($trxId),
                ...($payout->owner()?->profile?->only(InstructorProfile::PAYOUT_DETAILS) ?? []),
                'note' => filled($note) ? trim($note) : null,
            ]);
            $this->tell($payout);

            return $payout;
        });
    }

    /** The admin turned it down: the money is back in their balance. */
    public function reject(Admin $admin, AffiliatePayout|InstructorPayout $payout, string $reason): AffiliatePayout|InstructorPayout
    {
        return DB::transaction(function () use ($admin, $payout, $reason) {
            $payout = $payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            $this->mustBeOpen($payout);

            $payout->update([
                'status' => PayoutStatus::Rejected,
                'rejected_by' => $admin->id,
                'rejected_at' => now(),
                'reject_reason' => trim($reason),
            ]);
            $this->tell($payout);

            return $payout;
        });
    }

    /** The words for a reason code. */
    public function message(string $reason, Affiliate|Instructor $user): string
    {
        return match ($reason) {
            self::OPEN_REQUEST => 'You already have a payout request waiting. You can ask again once it is paid, rejected or cancelled.',
            self::NO_DETAILS => 'Complete your profile with where we should send your money (payment details) first.',
            default => 'You can ask for a payout once you have at least ৳'.number_format($this->minimum($user), 2).' available.',
        };
    }

    /** Their commissions / earnings. */
    public function rows(Affiliate|Instructor $user): Builder
    {
        return $user instanceof Affiliate
            ? AffiliateCommission::query()->where('affiliate_id', $user->id)
            : InstructorEarning::query()->where('instructor_id', $user->id);
    }

    public function payouts(Affiliate|Instructor $user): HasMany
    {
        return $user->payouts();
    }

    /** Earned money past the hold, minus payouts requested or paid. */
    public function available(Affiliate|Instructor $user): float
    {
        $earned = $user instanceof Affiliate ? $this->rows($user)->available() : $this->rows($user);
        $taken = $this->payouts($user)->whereIn('status', PayoutStatus::TAKEN);

        return max(0.0, round($this->sum($earned) - $this->sum($taken), 2));
    }

    /** The smallest payout: the minimum of Payout Settings, never less than one step. */
    public function minimum(Affiliate|Instructor $user): float
    {
        return max((float) self::STEP, (float) $this->settings($user)->min_payout_amount);
    }

    private function openRequest(Affiliate|Instructor $user): AffiliatePayout|InstructorPayout|null
    {
        return $this->payouts($user)->where('status', PayoutStatus::Requested)->latest('id')->first();
    }

    /** A whole multiple of STEP, at least the minimum, at most the balance. */
    private function checkAmount(Affiliate|Instructor $user, mixed $amount, float $available): float
    {
        $max = $this->round($available);
        $error = match (true) {
            ! is_numeric($amount) => 'Enter an amount.',
            fmod((float) $amount, self::STEP) != 0.0 => 'The amount must be a round figure: a multiple of ৳'.number_format(self::STEP, 2).' (e.g. ৳500.00, ৳1,200.00).',
            (float) $amount < $this->minimum($user) => 'The smallest payout is ৳'.number_format($this->minimum($user), 2).'.',
            (float) $amount > $max => 'You can ask for at most ৳'.number_format($max, 2).' now.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['amount' => $error]);
        }

        return (float) $amount;
    }

    private function reason(Affiliate|Instructor $user, float $available, bool $open): ?string
    {
        $profile = $user->profile;

        return match (true) {
            $open => self::OPEN_REQUEST,
            ! $profile || ! $profile->hasPayoutDetails() => self::NO_DETAILS,
            $this->round($available) < $this->minimum($user) => self::BELOW_MINIMUM,
            default => null,
        };
    }

    /** Down to a whole step: 1,413.50 -> 1,400. */
    private function round(float $amount): float
    {
        return (float) (floor($amount / self::STEP + 1e-9) * self::STEP);
    }

    private function mustBeOpen(AffiliatePayout|InstructorPayout $payout): void
    {
        if ($payout->status !== PayoutStatus::Requested) {
            throw ValidationException::withMessages(['payout' => 'This payout was already '.$payout->status->value.'.']);
        }
    }

    private function tell(AffiliatePayout|InstructorPayout $payout): void
    {
        $user = $payout->owner();
        $payout->status === PayoutStatus::Paid
            ? $this->notifier->payoutPaid($user, $payout)
            : $this->notifier->payoutRejected($user, $payout);

        SendPayoutUpdate::dispatch($payout instanceof AffiliatePayout ? 'affiliate' : 'instructor', $payout->id);
    }

    private function settings(Affiliate|Instructor $user): PayoutSetting
    {
        return $user instanceof Affiliate ? PayoutSetting::forAffiliates() : PayoutSetting::forInstructors();
    }

    private function sum(Builder|HasMany $query): float
    {
        return round((float) $query->sum('amount'), 2);
    }
}
