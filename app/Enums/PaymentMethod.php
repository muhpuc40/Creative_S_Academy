<?php

namespace App\Enums;

/** How a student pays (and how an affiliate or instructor is paid): mobile banking, cash or bank. */
enum PaymentMethod: string
{
    case Mfs = 'mfs';
    case Cash = 'cash';
    case Bank = 'bank';

    /** As shown in payout settings. */
    public function payoutLabel(): string
    {
        return match ($this) {
            self::Mfs => 'Mobile banking (bKash, Nagad, Rocket)',
            self::Bank => 'Bank transfer',
            self::Cash => 'Cash',
        };
    }
}
