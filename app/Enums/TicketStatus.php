<?php

namespace App\Enums;

/**
 * A support ticket: open (waiting for an admin; new, or the user replied), answered (an admin
 * replied; waiting for the user) or closed (by either side; final, no more replies).
 */
enum TicketStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Answered => 'Answered',
            self::Closed => 'Closed',
        };
    }
}
