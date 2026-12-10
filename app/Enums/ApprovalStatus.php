<?php

namespace App\Enums;

/** An instructor's sign-up: waits for an admin (pending), then approved or rejected. */
enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
