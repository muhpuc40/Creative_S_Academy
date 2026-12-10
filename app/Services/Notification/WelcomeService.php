<?php

namespace App\Services\Notification;

use App\Jobs\SendWelcomeEmail;
use App\Models\Affiliate;
use App\Models\Instructor;
use App\Models\Student;

/**
 * Welcome messages (bell) and welcome emails (queued: SendWelcomeEmail).
 *  - a student (signed up, or added by an admin): both at once
 *  - an affiliate or instructor added by an admin: approved() at once, the email says how to set a password
 *  - an affiliate or instructor: a "we're reviewing your account" message at sign-up; the welcome
 *    email comes with approved() - when an admin approves them, or at sign-up when the affiliate
 *    program approves sign-ups by itself
 * Each part on its own: a failure is logged (rescue) and never stops the sign-up or the approval.
 */
class WelcomeService
{
    public function __construct(private StudentNotifier $students, private PanelNotifier $panels) {}

    public function welcome(Student|Affiliate|Instructor $user, bool $byAdmin = false): void
    {
        if ($user instanceof Student) {
            rescue(fn () => $this->students->welcome($user));
            $this->email($user, $byAdmin);

            return;
        }

        if ($this->isApproved($user)) {
            $this->approved($user);

            return;
        }

        rescue(fn () => $this->panels->underReview($user));
    }

    /** An affiliate or instructor is approved (or added by an admin: $byAdmin): bell message + welcome email. */
    public function approved(Affiliate|Instructor $user, bool $byAdmin = false): void
    {
        rescue(fn () => $this->panels->approved($user));
        $this->email($user, $byAdmin);
    }

    private function isApproved(Affiliate|Instructor $user): bool
    {
        return $user instanceof Affiliate
            ? (bool) $user->profile?->isApproved()
            : $user->isApproved();
    }

    private function email(Student|Affiliate|Instructor $user, bool $byAdmin = false): void
    {
        if (blank($user->email)) {
            return;
        }

        rescue(function () use ($user, $byAdmin) {
            SendWelcomeEmail::dispatch($user->getMorphClass(), $user->getKey(), $byAdmin);
        });
    }
}
