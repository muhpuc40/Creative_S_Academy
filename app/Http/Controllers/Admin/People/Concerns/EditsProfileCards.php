<?php

namespace App\Http\Controllers\Admin\People\Concerns;

use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\Instructor;
use App\Models\InstructorProfile;
use App\Services\People\ProfileDetailsService;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The Profile tab edit dialogs that affiliates and instructors share: Personal, Payment receiving and Identity.
 * The admin corrects one card at a time, so nothing beyond the account fields is required.
 * The using controller injects ProfileDetailsService as $this->details.
 */
trait EditsProfileCards
{
    /** photo, name, email, mobile (the account) + address, district (the profile) */
    private function savePersonal(Request $request, Affiliate|Instructor $user, AffiliateProfile|InstructorProfile $profile): void
    {
        $table = $user->getTable();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique($table, 'email')->ignore($user->id)],
            'phone' => ['required', 'regex:/^01[3-9]\d{8}$/', Rule::unique($table, 'phone')->ignore($user->id)],
            'address' => ['nullable', 'string', 'max:500'],
            'district' => ['nullable', 'string', 'max:60'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
        ], ['phone.regex' => 'Enter an 11-digit mobile number starting with 01.']);

        $oldAvatar = $user->avatar;
        $user->fill(['name' => trim($data['name']), 'email' => strtolower(trim($data['email'])), 'phone' => $data['phone']]);
        if ($request->hasFile('avatar')) {
            $user->avatar = Media::store($request->file('avatar'), 'avatars');
        } elseif ($request->boolean('remove_avatar')) {
            $user->avatar = null;
        }
        $user->save();
        if ($user->avatar !== $oldAvatar) {
            Media::delete($oldAvatar); // only after the new one is saved
        }

        $profile->update(['address' => $this->text($data['address'] ?? null), 'district' => $this->text($data['district'] ?? null)]);
    }

    /** payout method, provider / bank, branch, account, holder ("Not set" clears them) */
    private function savePayment(Request $request, AffiliateProfile|InstructorProfile $profile): void
    {
        $method = $request->input('payout_method');
        $data = $request->validate([
            'payout_method' => ['nullable', Rule::in(['mfs', 'bank'])],
            'payout_provider' => ['required_with:payout_method', 'nullable', 'string', 'max:60', Rule::when($method === 'mfs', [Rule::in($profile::MFS_PROVIDERS)])],
            'payout_account' => ['required_with:payout_method', 'nullable', 'string', 'max:60'],
            'payout_account_name' => ['required_with:payout_method', 'nullable', 'string', 'max:120'],
            'payout_branch' => ['required_if:payout_method,bank', 'nullable', 'string', 'max:100'],
        ], $this->details->messages());

        $profile->update(filled($data['payout_method'] ?? null) ? [
            'payout_method' => $data['payout_method'],
            'payout_provider' => trim($data['payout_provider']),
            'payout_account' => trim($data['payout_account']),
            'payout_account_name' => trim($data['payout_account_name']),
            'payout_branch' => $data['payout_method'] === 'bank' ? trim($data['payout_branch']) : null,
        ] : array_fill_keys(['payout_method', 'payout_provider', 'payout_account', 'payout_account_name', 'payout_branch'], null));
    }

    /** ID type, number, and a new ID file (replaces the old one); $folder = affiliate | instructor */
    private function saveIdentity(Request $request, AffiliateProfile|InstructorProfile $profile, string $folder): void
    {
        $data = $request->validate([
            'id_type' => ['nullable', Rule::in(array_keys($profile::ID_TYPES))],
            'id_number' => ['nullable', 'string', 'max:30'],
            'id_document' => ['nullable', 'file', 'mimes:'.implode(',', ProfileDetailsService::ID_FILE_TYPES), 'max:'.ProfileDetailsService::ID_FILE_KB],
        ], $this->details->messages());

        $profile->id_type = $data['id_type'] ?? null;
        $profile->id_number = $this->text($data['id_number'] ?? null);
        $this->details->saveWithIdDocument($profile, $request->file('id_document'), $folder);
    }

    /** trimmed, or null when empty */
    private function text(mixed $value): ?string
    {
        return filled($value) ? trim((string) $value) : null;
    }
}
