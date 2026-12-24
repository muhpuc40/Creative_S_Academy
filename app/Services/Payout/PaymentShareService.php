<?php

namespace App\Services\Payout;

use App\Enums\AmountType;
use App\Models\AffiliateCommission;
use App\Models\AffiliateConversion;
use App\Models\InstructorFundEntry;
use App\Models\OrderItemInstallment;
use App\Models\Payment;
use App\Models\PayoutSetting;

/**
 * Who earns what from ONE verified payment for one course (a full payment, one installment or a
 * renewal fee). Called once per paid due when a payment is verified (PaymentService::verify, which
 * admin-recorded payments use too):
 *   - Affiliate: if the course was sold through them (an affiliate_conversions row) and it is not a
 *     renewal, their program % of this payment -> affiliate_commissions.
 *   - Instructors: their % of this payment -> the batch's Instructor fund (instructor_fund_entries),
 *     renewals included. The admin settles the fund among the batch's instructors later.
 *   - The admin keeps the rest.
 * Both rates are COPIED at this moment (a later Payout Settings change never touches earned rows),
 * and a commission is on hold until verified + hold_days (an instructor's hold starts later, when the fund
 * is settled: SettlementService). One share per due, ever: calling
 * this again for the same due changes nothing. A free due (0) earns nothing. The caller holds the
 * DB transaction and has already run EnrollmentService::syncItemState (which makes the conversion).
 */
class PaymentShareService
{
    public function record(OrderItemInstallment $due, ?Payment $payment): void
    {
        $amount = round((float) $due->amount, 2);
        if ($amount <= 0) {
            return;
        }

        $item = $due->item;
        if (! $item) {
            return;
        }

        $affiliate = $item->isRenewal() ? 0.0 : $this->affiliateShare($due, $payment, $amount);
        // never more than the payment: the instructors' share is at most what the affiliate left
        $this->instructorShare($due, $payment, $amount, round($amount - $affiliate, 2));
    }

    /** $percent of $amount, worked out in whole paisa (half rounds up). Also shows the affiliate dashboard's "You earn". */
    public static function percentOf(float $amount, float $percent): float
    {
        return round(round($amount * 100) * $percent / 100) / 100;
    }

    /** The commission made (0 when none). */
    private function affiliateShare(OrderItemInstallment $due, ?Payment $payment, float $amount): float
    {
        $conversion = AffiliateConversion::with('affiliate.profile')->where('order_item_id', $due->order_item_id)->first();
        $settings = PayoutSetting::forAffiliates();
        $affiliate = $conversion?->affiliate;

        // program off, or the affiliate suspended / no longer approved since the sale: nothing new
        if (! $conversion || ! $settings->is_active || ! $affiliate?->isActive() || ! $affiliate->profile?->isApproved()) {
            return 0.0;
        }

        $share = self::percentOf($amount, (float) $settings->commission_percent);
        if ($share <= 0 || AffiliateCommission::where('order_item_installment_id', $due->id)->exists()) {
            return 0.0;
        }

        AffiliateCommission::create([
            'affiliate_id' => $conversion->affiliate_id,
            'affiliate_conversion_id' => $conversion->id,
            'order_item_installment_id' => $due->id,
            'payment_id' => $payment?->id,
            'rate_type' => AmountType::Percent,
            'rate_value' => $settings->commission_percent,
            'base_amount' => $amount,
            'amount' => $share,
            'available_at' => now()->addDays((int) $settings->hold_days),
        ]);

        return $share;
    }

    private function instructorShare(OrderItemInstallment $due, ?Payment $payment, float $amount, float $atMost): void
    {
        $settings = PayoutSetting::forInstructors();
        if (! $settings->is_active) {
            return;
        }

        $share = min(self::percentOf($amount, (float) $settings->commission_percent), $atMost);
        if ($share <= 0 || InstructorFundEntry::where('order_item_installment_id', $due->id)->exists()) {
            return;
        }

        InstructorFundEntry::create([
            'batch_list_id' => $due->item->batch_list_id,
            'order_item_id' => $due->order_item_id,
            'order_item_installment_id' => $due->id,
            'payment_id' => $payment?->id,
            'rate_percent' => $settings->commission_percent,
            'base_amount' => $amount,
            'amount' => $share,
        ]);
    }
}
