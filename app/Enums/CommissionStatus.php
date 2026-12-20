<?php

namespace App\Enums;

/**
 * An affiliate commission (one verified payment) or an instructor earning (one settlement share).
 * available: theirs (a commission is on hold until available_at, then ready); requested: in an open payout
 * request; paid: the payout was paid.
 */
enum CommissionStatus: string
{
    case Available = 'available';
    case Requested = 'requested';
    case Paid = 'paid';
}
