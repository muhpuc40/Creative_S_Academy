<?php

namespace App\Services\Enrollment;

use App\Enums\AmountType;
use App\Enums\AttributionStatus;
use App\Enums\CommissionStatus;
use App\Enums\ConversionStatus;
use App\Enums\InstallmentStatus;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateCommission;
use App\Models\AffiliateConversion;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemInstallment;
use App\Models\PayoutSetting;
use App\Services\Certificate\CertificateService;
use Carbon\CarbonInterface;

/**
 * What one course's payment state means, independent of every other course in the same order -
 * shared by PaymentService (a verified payment) and CheckoutService (an order born already paid
 * in full, e.g. a 100% voucher) so enrollment/affiliate logic is written exactly once. Caller is
 * responsible for the surrounding DB transaction; this class only ever touches rows for the one
 * OrderItem it's given, and every write here is idempotent - safe to call again for an item whose
 * state didn't actually change.
 */
class EnrollmentService
{
    /** syncItemState() results: the course just opened / a paid renewal just extended access. */
    public const ENROLLED = 'enrolled';
    public const RENEWED = 'renewed';

    public function __construct(private CertificateService $certificates) {}

    /**
     * Master-plan core:
     *   - As soon as this item has at least one paid installment, it's enrolled (one row in
     *     enrolled_user_list, per order_item - module access then follows purely from
     *     OrderItem::canAccessModule(), which looks at THIS item's own installments).
     *   - The FIRST time it gets enrolled, an affiliate_conversions row (+ a "pending" commission)
     *     is made, if this order carries an attribution - "made when the enrollment is created",
     *     per that table's own comment.
     *   - Once every installment for this item is paid, its commission (if any) is released from
     *     "pending" to "available" - see available_at's own comment on why this isn't the same
     *     moment as enrollment for an installment-plan course. For an item that's born fully paid
     *     in one shot (full payment plan, or a 100%-discounted order), both conditions are true
     *     on the very first call, so enrollment and commission release happen together - same as
     *     a single-installment course verified in one payment.
     *
     * Returns what changed for the student, for the caller's notification: ENROLLED, RENEWED or null.
     */
    public function syncItemState(OrderItem $item, Order $order): ?string
    {
        $allPaid = $item->installments->isNotEmpty()
            && $item->installments->every(fn(OrderItemInstallment $i) => $i->status === InstallmentStatus::Paid);

        // A renewal never enrolls (or pays an affiliate): once paid, it extends the access period.
        if ($item->isRenewal()) {
            return $allPaid && $this->applyRenewal($item) ? self::RENEWED : null;
        }
        $changed = null;
        $anyPaid = $item->installments->contains(fn(OrderItemInstallment $i) => $i->status === InstallmentStatus::Paid);

        if ($anyPaid) {
            $alreadyEnrolled = Enrollment::where('order_item_id', $item->id)->exists();

            if (!$alreadyEnrolled) {
                Enrollment::create([
                    'student_id' => $order->student_id,
                    'order_item_id' => $item->id,
                    'course_list_id' => $item->course_list_id,
                    'batch_list_id' => $item->batch_list_id,
                    'enrolled_at' => now(),
                    'access_expires_at' => $this->accessExpiry($item),
                ]);

                $this->createAffiliateConversion($item, $order);
                $changed = self::ENROLLED;
            }
        }

        if ($allPaid) {
            $this->releaseCommission($item);

            // the last due of a course the student already completed: issue its certificate now
            if ($enrollment = Enrollment::where('order_item_id', $item->id)->first()) {
                $this->certificates->issueFor($enrollment);
            }
        }

        return $changed;
    }

    /**
     * A paid renewal: access_expires_at moves to the later of today and the old end, plus the
     * renewal_days of the price it was bought at. Applied once (renewed_until marks it).
     * Returns whether it was applied now.
     */
    private function applyRenewal(OrderItem $item): bool
    {
        if ($item->renewed_until !== null) {
            return false;
        }

        $enrollment = Enrollment::whereKey($item->renews_enrollment_id)->lockForUpdate()->first();
        $days = (int) ($item->price?->renewal_days ?? 0);
        if (!$enrollment || $days < 1) {
            return false;
        }

        $from = $enrollment->access_expires_at && $enrollment->access_expires_at->isFuture()
            ? $enrollment->access_expires_at->copy()
            : now();
        $until = $from->addDays($days);

        $enrollment->forceFill(['access_expires_at' => $until])->save();
        $item->forceFill(['renewed_until' => $until])->save();

        return true;
    }

    /**
     * When videos, recordings and resources lock again: access_days of the price the student
     * actually bought (a later price change never affects them), counted from the batch start or
     * today, whichever is later. null = the price has no access limit.
     */
    private function accessExpiry(OrderItem $item): ?CarbonInterface
    {
        $days = (int) ($item->price?->access_days ?? 0);
        if ($days < 1) {
            return null;
        }

        $start = $item->batch?->start_date;
        $from = $start && $start->isFuture() ? $start->copy()->startOfDay() : now();

        return $from->copy()->addDays($days);
    }

    /** One row per order_item, made once, the moment it's first enrolled. */
    private function createAffiliateConversion(OrderItem $item, Order $order): void
    {
        if (!$order->affiliate_attribution_id) {
            return;
        }

        $attribution = AffiliateAttribution::with('affiliate.profile')->find($order->affiliate_attribution_id);

        // Suspended (or no longer approved) since the order was placed: no new commission.
        if (!$attribution || !$attribution->affiliate?->isActive() || !$attribution->affiliate->profile?->isApproved()) {
            return;
        }

        $settings = PayoutSetting::forAffiliates();

        $conversion = AffiliateConversion::create([
            'affiliate_id' => $attribution->affiliate_id,
            'affiliate_attribution_id' => $attribution->id,
            'order_list_id' => $order->id,
            'order_item_id' => $item->id,
            'student_id' => $order->student_id,
            'sale_amount' => $item->net_price,
            'status' => ConversionStatus::Confirmed,
            'converted_at' => now(),
        ]);

        // the affiliate's share of the price the student pays (Payout > Settings); the rate is copied
        $commissionAmount = round((float) $item->net_price * (float) $settings->commission_percent / 100, 2);

        AffiliateCommission::create([
            'affiliate_id' => $attribution->affiliate_id,
            'affiliate_conversion_id' => $conversion->id,
            'rate_type' => AmountType::Percent,
            'rate_value' => $settings->commission_percent,
            'base_amount' => $item->net_price,
            'amount' => $commissionAmount,
            'status' => CommissionStatus::Pending,
        ]);

        if ($attribution->status !== AttributionStatus::Converted) {
            $attribution->update(['status' => AttributionStatus::Converted]);
        }
    }

    /**
     * Flips a "pending" commission to "available" once its course is fully paid. available_at is
     * set to now + hold_days: the commission is credited now, but a future Payout API is where
     * admin would actually filter on available_at having passed before paying it out.
     */
    private function releaseCommission(OrderItem $item): void
    {
        $conversion = AffiliateConversion::where('order_item_id', $item->id)->first();
        if (!$conversion) {
            return;
        }

        $commission = AffiliateCommission::where('affiliate_conversion_id', $conversion->id)->first();
        if (!$commission || $commission->status !== CommissionStatus::Pending) {
            return;
        }

        $holdDays = (int) PayoutSetting::forAffiliates()->hold_days;
        $commission->update([
            'status' => CommissionStatus::Available,
            'available_at' => now()->addDays($holdDays),
        ]);
    }
}
