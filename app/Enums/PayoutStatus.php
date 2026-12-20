<?php

namespace App\Enums;

/** A payout request of an affiliate or an instructor: requested, then paid or rejected by an admin. */
enum PayoutStatus: string
{
    case Requested = 'requested';
    case Paid = 'paid';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::Paid => 'Paid',
            self::Rejected => 'Rejected',
        };
    }
}
