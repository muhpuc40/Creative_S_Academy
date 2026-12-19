<?php

namespace App\Models;

use App\Models\Concerns\HasProfileDetails;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An instructor's Complete profile details (address, professional info, identity, payment receiving).
 * Created the first time they save the form in the instructor panel. Login data, approval, designation and bio
 * stay on Instructor.
 */
class InstructorProfile extends Model
{
    use HasProfileDetails;

    /** The Complete profile form must fill all of these (plus designation on the instructor; payout_branch only for a bank). */
    public const REQUIRED_DETAILS = [
        'address', 'district', 'company', 'skills', 'experience_years', 'social_url', 'teach_subjects',
        'id_type', 'id_number', 'payout_method', 'payout_provider', 'payout_account', 'payout_account_name',
    ];

    protected $table = 'instructor_profiles';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'experience_years' => 'integer',
        ];
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }
}
