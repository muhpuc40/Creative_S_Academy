<?php

namespace App\Services\Payout;

use App\Enums\CommissionStatus;
use App\Enums\PayoutStatus;
use App\Jobs\SendPayoutUpdate;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\InstructorPayout;
use App\Models\PayoutSetting;
use App\Services\Notification\PanelNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payouts, the same for affiliates and instructors:
 *   - their money rows: affiliate_commissions (each on hold until available_at, then ready) and
 *     instructor_earnings (theirs at once, when the admin settles a batch's fund);
 *   - request(): all their ready money in one request, when it is at least the minimum payout of
 *     Payout Settings, their payment details are filled in and no other request is open;
 *   - pay(): the admin sent the money (with its reference) -> paid; reject(): with a reason -> the
 *     money is ready again. They get a bell notification and an email either way.
 * Where to send the money is read from their Complete profile when the admin pays.
 */
class PayoutService
{
    /** Why a request can't be made (request() and summary()['reason']). */
    public const OPEN_REQUEST = 'open_request';
    public const NO_DETAILS = 'no_payment_details';
    public const BELOW_MINIMUM = 'below_minimum';

    public function __construct(private PanelNotifier $notifier) {}

    /** What the panel's payouts page shows on top. */
    public function summary(Affiliate|Instructor $user): array
    {
        $settings = $this->settings($user);
        $ready = $this->sum($this->ready($user));
        $open = $this->payouts($user)->where('status', PayoutStatus::Requested)->latest('id')->first();

        return [
            'ready' => $ready,
            'on_hold' => $user instanceof Affiliate
                ? $this->sum($this->rows($user)->where('status', CommissionStatus::Available)->where('available_at', '>', now()))
                : 0.0,
            'requested' => $this->sum($this->rows($user)->where('status', CommissionStatus::Requested)),
            'paid' => $this->sum($this->rows($user)->where('status', CommissionStatus::Paid)),
            'minimum' => (float) $settings->min_payout_amount,
            'payout_day' => (int) $settings->payout_day,
            'open_request' => $open?->id,
            'can_request' => $this->reason($user, $ready, $open !== null) === null,
            'reason' => $this->reason($user, $ready, $open !== null),
        ];
    }

    /** They ask for all their ready money. */
    public function request(Affiliate|Instructor $user): AffiliatePayout|InstructorPayout
    {
        return DB::transaction(function () use ($user) {
            // one request at a time: lock the account row so two clicks can't both pass the checks
            $user::query()->whereKey($user->id)->lockForUpdate()->first();

            $open = $this->payouts($user)->where('status', PayoutStatus::Requested)->exists();
            $rows = $this->ready($user)->lockForUpdate()->get();
            $total = round((float) $rows->sum('amount'), 2);

            if ($why = $this->reason($user, $total, $open)) {
                throw ValidationException::withMessages(['payout' => $this->message($why, $user)]);
            }

            $payout = $this->payouts($user)->create([
                'amount' => $total,
                'status' => PayoutStatus::Requested,
                'requested_at' => now(),
            ]);
            $this->rows($user)->whereKey($rows->modelKeys())->update([
                'status' => CommissionStatus::Requested,
                $this->payoutKey($user) => $payout->id,
            ]);

            return $payout;
        });
    }

    /** The admin sent the money. */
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
                'note' => filled($note) ? trim($note) : null,
            ]);
            $payout->{$this->rowsRelation($payout)}()->update(['status' => CommissionStatus::Paid, 'paid_at' => now()]);

            $this->tell($payout);

            return $payout;
        });
    }

    /** The admin turned it down: the money is theirs (ready) again. */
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
            $payout->{$this->rowsRelation($payout)}()->update([
                'status' => CommissionStatus::Available,
                $this->payoutKey($payout->owner()) => null,
            ]);

            $this->tell($payout);

            return $payout;
        });
    }

    /** The words for a reason code. */
    public function message(string $reason, Affiliate|Instructor $user): string
    {
        return match ($reason) {
            self::OPEN_REQUEST => 'You already have a payout request waiting. You can ask again once it is paid or rejected.',
            self::NO_DETAILS => 'Add where we should send your money (Settings > Complete profile) first.',
            default => 'You can ask for a payout once you have at least ৳'.number_format((float) $this->settings($user)->min_payout_amount).' ready.',
        };
    }

    /** Their commissions / earnings. */
    public function rows(Affiliate|Instructor $user): Builder
    {
        return $user instanceof Affiliate
            ? AffiliateCommission::query()->where('affiliate_id', $user->id)
            : InstructorEarning::query()->where('instructor_id', $user->id);
    }

    /** The rows a request would take now: theirs, and (commissions) past the hold. */
    public function ready(Affiliate|Instructor $user): Builder
    {
        $rows = $this->rows($user)->where('status', CommissionStatus::Available);

        return $user instanceof Affiliate
            ? $rows->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            : $rows;
    }

    public function payouts(Affiliate|Instructor $user)
    {
        return $user->payouts();
    }

    private function reason(Affiliate|Instructor $user, float $ready, bool $open): ?string
    {
        $profile = $user->profile;

        return match (true) {
            $open => self::OPEN_REQUEST,
            ! $profile || ! $profile->hasPayoutDetails() => self::NO_DETAILS,
            $ready <= 0 || $ready < (float) $this->settings($user)->min_payout_amount => self::BELOW_MINIMUM,
            default => null,
        };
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

    private function payoutKey(Affiliate|Instructor $user): string
    {
        return $user instanceof Affiliate ? 'affiliate_payout_id' : 'instructor_payout_id';
    }

    private function rowsRelation(AffiliatePayout|InstructorPayout $payout): string
    {
        return $payout instanceof AffiliatePayout ? 'commissions' : 'earnings';
    }

    private function sum(Builder $query): float
    {
        return round((float) $query->sum('amount'), 2);
    }
}
