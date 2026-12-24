<?php

namespace App\Services\Notification;

use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Models\Batch;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\InstructorPayout;
use App\Models\SupportTicket;
use App\Notifications\BellAlert;

/**
 * Every message an affiliate or instructor gets on their notification bell (in their panel), worded
 * in one place - StudentNotifier does the same for students. Each method sends at once (one row).
 * Links are paths in that user's panel.
 *
 *   kinds: welcome, approved, rejected, suspended, reactivated, support_replied (the panel picks the icon from it)
 */
class PanelNotifier
{
    /** A new account waiting for an admin. */
    public function underReview(Affiliate|Instructor $user): void
    {
        $user instanceof Affiliate
            ? $this->send($user, 'welcome', 'Welcome to the affiliate program',
                "Thanks for signing up. We're reviewing your account and will let you know here once it's approved.", '/')
            : $this->send($user, 'welcome', 'Welcome to '.config('app.name'),
                "Thanks for signing up. We're reviewing your account and will let you know here once it's approved. Meanwhile, add your photo and title in Settings.", '/settings');
    }

    /** Approved by an admin (or at once, when the affiliate program approves sign-ups by itself). */
    public function approved(Affiliate|Instructor $user): void
    {
        $user instanceof Affiliate
            ? $this->send($user, 'approved', 'Your account is approved',
                'Copy your affiliate link from the dashboard and start sharing. You earn a commission on every course bought through it.', '/')
            : $this->send($user, 'approved', 'Your account is approved',
                'Welcome aboard! An admin will assign you to batches; they will show up on your dashboard.', '/');
    }

    public function rejected(Affiliate|Instructor $user): void
    {
        $this->send($user, 'rejected', 'Your sign-up was not approved',
            "Your account wasn't approved. If you think this is a mistake, please contact us.", '/');
    }

    /** Affiliates only: an instructor's suspension signs them out, so they couldn't read it. */
    public function suspended(Affiliate $affiliate): void
    {
        $this->send($affiliate, 'suspended', 'Your affiliate account is paused',
            "Your affiliate link doesn't track new referrals for now. Please contact us to learn more.", '/');
    }

    public function reactivated(Affiliate|Instructor $user): void
    {
        $user instanceof Affiliate
            ? $this->send($user, 'reactivated', 'Your affiliate account is active again',
                'Your affiliate link tracks referrals again. Keep sharing!', '/')
            : $this->send($user, 'reactivated', 'Your account is active again', 'You can use your instructor panel again.', '/');
    }

    /** An admin replied to their support ticket. Opens the ticket in their panel. */
    public function supportReplied(Affiliate|Instructor $user, SupportTicket $ticket): void
    {
        $this->send($user, 'support_replied', 'New reply to your support ticket',
            "{$ticket->ticket_no}: {$ticket->subject}", '/support/'.rawurlencode($ticket->ticket_no));
    }

    /** An admin shared a batch's Instructor fund: this part is theirs now. Opens their payouts page. */
    public function earningAdded(Instructor $instructor, InstructorEarning $earning, Batch $batch): void
    {
        $this->send($instructor, 'earning_added', 'You received ৳'.number_format((float) $earning->amount, 2),
            "Your share from {$batch->name} ({$batch->code}) ".($earning->displayStatus() === 'on_hold'
                ? 'will be in your balance on '.$earning->available_at->format('d M Y').'.' : 'is in your balance.'), '/earnings');
    }

    /** An admin paid their payout request. Opens their payouts page. */
    public function payoutPaid(Affiliate|Instructor $user, AffiliatePayout|InstructorPayout $payout): void
    {
        $this->send($user, 'payout_paid', 'Your payout was sent',
            '৳'.number_format((float) $payout->amount, 2).' was sent to you. Reference: '.$payout->trx_id.'.', '/payouts');
    }

    /** An admin rejected their payout request: the money is ready to ask for again. */
    public function payoutRejected(Affiliate|Instructor $user, AffiliatePayout|InstructorPayout $payout): void
    {
        $this->send($user, 'payout_rejected', 'Your payout request was not approved',
            $payout->reject_reason.' The money is in your balance again.', '/payouts');
    }

    private function send(Affiliate|Instructor $user, string $kind, string $title, string $body, string $url): void
    {
        $user->notify(new BellAlert($kind, $title, $body, $url));
    }
}
