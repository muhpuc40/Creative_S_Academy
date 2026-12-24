<?php

namespace App\Models\Concerns;

/**
 * The "Complete profile" details kept on AffiliateProfile and InstructorProfile: address, identity and
 * payment-receiving info, plus each role's own fields. Sign-up only asks name, email, phone and password (on the
 * account table); the rest is filled in later from the panel. The using model lists its required fields in
 * REQUIRED_DETAILS.
 */
trait HasProfileDetails
{
    /** Columns shared by both profile tables (each adds its own). */
    public const SHARED_DETAILS = [
        'address', 'district', 'id_type', 'id_number',
        'payout_method', 'payout_provider', 'payout_account', 'payout_account_name', 'payout_branch',
    ];

    /** Where to send their money. A paid payout keeps its own copy (same column names). */
    public const PAYOUT_DETAILS = ['payout_method', 'payout_provider', 'payout_account', 'payout_account_name', 'payout_branch'];

    public const ID_TYPES = ['nid' => 'National ID (NID)', 'passport' => 'Passport'];

    public const MFS_PROVIDERS = ['bKash', 'Nagad', 'Rocket'];

    /** Every required field is filled, the ID scan is uploaded, and a bank payout also has its branch. */
    public function isComplete(): bool
    {
        foreach ([...static::REQUIRED_DETAILS, 'id_documents'] as $field) {
            $value = $this->{$field};
            if ($value === null || $value === '' || $value === []) {
                return false;
            }
        }

        return $this->payout_method !== 'bank' || filled($this->payout_branch);
    }

    /** Where to send their money is filled in (method, provider, account, holder; branch for a bank). */
    public function hasPayoutDetails(): bool
    {
        foreach (['payout_method', 'payout_provider', 'payout_account', 'payout_account_name'] as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        return $this->payout_method !== 'bank' || filled($this->payout_branch);
    }

        public function idTypeLabel(): ?string
    {
        return self::ID_TYPES[$this->id_type] ?? null;
    }
}
