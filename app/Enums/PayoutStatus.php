<?php

namespace App\Enums;

/** A payout request of an affiliate or an instructor: requested, then paid or rejected by an admin, or cancelled by them. */
enum PayoutStatus: string
{
    case Requested = 'requested';
    case Paid = 'paid';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    /** Money in these is out of their balance. */
    public const TAKEN = ['requested', 'paid'];

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::Paid => 'Paid',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
        };
    }
}
