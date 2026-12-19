<?php

namespace App\Services\People;

use App\Enums\PaymentMethod;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\Instructor;
use App\Models\InstructorProfile;
use App\Models\PayoutSetting;
use App\Support\PrivateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * The "Complete profile" form of an affiliate or instructor (their panel's Settings): validation, saving and the
 * JSON the panel reads. Sign-up only asks name, email, phone and password (the account table); everything here
 * is saved on the profile table (affiliate_profiles / instructor_profiles), except an instructor's designation,
 * which stays on instructors (students see it). The ID scan is kept on the private disk; only its owner and admins
 * can open it.
 */
class ProfileDetailsService
{
    public const MAX_PROMO_LINKS = 5;

    public const ID_FILE_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    public const ID_FILE_KB = 5120;

    private const DIRECTORY = 'id-documents';

    /** Payout methods the form offers: those turned on in Payout > Settings, minus cash (an admin-only way to pay). */
    public function payoutMethods(Affiliate|Instructor $user): array
    {
        $settings = $user instanceof Affiliate ? PayoutSetting::forAffiliates() : PayoutSetting::forInstructors();
        $methods = array_values(array_intersect((array) $settings->payout_methods, [PaymentMethod::Mfs->value, PaymentMethod::Bank->value]));

        return $methods ?: [PaymentMethod::Mfs->value, PaymentMethod::Bank->value];
    }

    /** $payoutMethod = the method being sent (an mfs provider must be bKash, Nagad or Rocket). */
    public function rules(Affiliate|Instructor $user, ?string $payoutMethod): array
    {
        $profile = $this->profile($user);
        $url = ['string', 'max:255', 'url:http,https'];

        $rules = [
            'address' => ['required', 'string', 'max:500'],
            'district' => ['required', 'string', 'max:60'],
            'id_type' => ['required', Rule::in(array_keys($profile::ID_TYPES))],
            'id_number' => ['required', 'string', 'max:30'],
            // required the first time; afterwards only to replace the one on file
            'id_document' => [$profile->id_documents ? 'nullable' : 'required', 'file', 'mimes:'.implode(',', self::ID_FILE_TYPES), 'max:'.self::ID_FILE_KB],
            'payout_method' => ['required', Rule::in($this->payoutMethods($user))],
            'payout_provider' => ['required', 'string', 'max:60', Rule::when($payoutMethod === 'mfs', [Rule::in($profile::MFS_PROVIDERS)])],
            'payout_account' => ['required', 'string', 'max:60'],
            'payout_account_name' => ['required', 'string', 'max:120'],
            'payout_branch' => ['required_if:payout_method,bank', 'nullable', 'string', 'max:100'],
        ];

        if ($user instanceof Affiliate) {
            return $rules + [
                'work_plan' => ['required', 'string', 'max:3000'],
                'promo_links' => ['required', 'array', 'min:1', 'max:'.self::MAX_PROMO_LINKS],
                'promo_links.*' => ['required', 'distinct', ...$url],
            ];
        }

        return $rules + [
            'designation' => ['required', 'string', 'max:120'],
            'company' => ['required', 'string', 'max:120'],
            'skills' => ['required', 'string', 'max:1000'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:60'],
            'social_url' => ['required', ...$url],
            'portfolio_url' => ['nullable', ...$url],
            'teach_subjects' => ['required', 'string', 'max:1000'],
            'demo_url' => ['nullable', ...$url],
        ];
    }

    public function messages(): array
    {
        return [
            'id_document.required' => 'Upload a photo or scan of your ID.',
            'id_document.mimes' => 'The ID file must be a JPG, PNG, WEBP or PDF.',
            'id_document.max' => 'The ID file can be at most 5 MB.',
            'payout_provider.in' => 'Choose bKash, Nagad or Rocket.',
            'payout_branch.required_if' => 'Enter the branch name.',
            'promo_links.required' => 'Add at least one link.',
            'promo_links.min' => 'Add at least one link.',
            'promo_links.max' => 'You can add up to '.self::MAX_PROMO_LINKS.' links.',
            'promo_links.*.url' => 'Each link must be a full web address (https://...).',
            'promo_links.*.distinct' => 'This link is already in the list.',
        ];
    }

    /** Saves validated data; a new ID file replaces (and deletes) the old one. */
    public function save(Affiliate|Instructor $user, array $data, ?UploadedFile $idDocument): void
    {
        $profile = $this->profile($user);
        $fields = [...$profile::SHARED_DETAILS, ...($user instanceof Affiliate
            ? ['work_plan', 'promo_links']
            : ['company', 'skills', 'experience_years', 'social_url', 'portfolio_url', 'teach_subjects', 'demo_url'])];

        foreach ($fields as $field) {
            $profile->{$field} = $this->clean($field, $data[$field] ?? null);
        }
        if ($profile->payout_method !== 'bank') {
            $profile->payout_branch = null;
        }

        if ($user instanceof Instructor) {
            $user->designation = $this->clean('designation', $data['designation'] ?? null);
            $user->save();
        }
        $this->saveWithIdDocument($profile, $idDocument, $user->userType());
    }

    /** Saves the profile row; a new ID file (if any) replaces the old one, which is deleted after the save. */
    public function saveWithIdDocument(AffiliateProfile|InstructorProfile $profile, ?UploadedFile $idDocument, string $userType): void
    {
        $old = null;
        if ($idDocument) {
            $old = $profile->id_documents;
            $profile->id_documents = PrivateFile::store($idDocument, self::DIRECTORY.'/'.$userType);
        }

        $profile->save();
        PrivateFile::delete($old);
    }

    /** The user's profile row: an affiliate always has one; an instructor's is made on their first save. */
    public function profile(Affiliate|Instructor $user): AffiliateProfile|InstructorProfile
    {
        return $user->profile ?? $user->profile()->make();
    }

    private function clean(string $field, mixed $value): mixed
    {
        return match (true) {
            $field === 'promo_links' => array_values(array_map('trim', $value)),
            is_string($value) => trim($value) !== '' ? trim($value) : null,
            default => $value,
        };
    }

    /** What the panel's Complete profile page reads. */
    public function toArray(Affiliate|Instructor $user): array
    {
        $profile = $this->profile($user);
        $own = $user instanceof Affiliate
            ? ['work_plan' => $profile->work_plan, 'promo_links' => $profile->promo_links ?? []]
            : [
                'designation' => $user->designation, 'company' => $profile->company, 'skills' => $profile->skills,
                'experience_years' => $profile->experience_years, 'social_url' => $profile->social_url,
                'portfolio_url' => $profile->portfolio_url, 'teach_subjects' => $profile->teach_subjects, 'demo_url' => $profile->demo_url,
            ];

        return [
            'complete' => $user->isProfileComplete(),
            'details' => [
                'address' => $profile->address,
                'district' => $profile->district,
                ...$own,
                'id_type' => $profile->id_type,
                'id_number' => $profile->id_number,
                'has_id_document' => filled($profile->id_documents),
                'payout_method' => $profile->payout_method,
                'payout_provider' => $profile->payout_provider,
                'payout_account' => $profile->payout_account,
                'payout_account_name' => $profile->payout_account_name,
                'payout_branch' => $profile->payout_branch,
            ],
            'options' => [
                'id_types' => $profile::ID_TYPES,
                'payout_methods' => $this->payoutMethods($user),
                'mfs_providers' => $profile::MFS_PROVIDERS,
                'max_promo_links' => self::MAX_PROMO_LINKS,
                'id_file_types' => self::ID_FILE_TYPES,
                'id_file_max_kb' => self::ID_FILE_KB,
            ],
        ];
    }
}
