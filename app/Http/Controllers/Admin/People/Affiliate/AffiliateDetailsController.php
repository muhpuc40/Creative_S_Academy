<?php

namespace App\Http\Controllers\Admin\People\Affiliate;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Services\People\ProfileDetailsService;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The edit dialogs on an affiliate's Profile tab: the admin corrects one card at a time.
 *   personal  photo, name, email, mobile (the account) + address, district
 *   payment   payout method, provider / bank, branch, account, holder ("Not set" clears them)
 *   identity  ID type, number, and a new ID file (replaces the old one)
 *   work      work plan and promotional links
 * Unlike the affiliate's own form, nothing beyond the account fields is required: the admin may fix one value.
 */
class AffiliateDetailsController extends Controller
{
    public function __construct(private ProfileDetailsService $details) {}

    /** PATCH /people/affiliates/{affiliate}/details/{section} */
    public function update(Request $request, Affiliate $affiliate, string $section): RedirectResponse
    {
        $profile = $affiliate->profile;
        abort_unless($profile, 404);

        match ($section) {
            'personal' => $this->personal($request, $affiliate, $profile),
            'payment' => $this->payment($request, $profile),
            'identity' => $this->identity($request, $profile),
            'work' => $this->work($request, $profile),
        };

        return redirect()->to(route('admin.affiliates.show', $affiliate).'#profile')
            ->with('success', 'Saved.');
    }

    private function personal(Request $request, Affiliate $affiliate, AffiliateProfile $profile): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('affiliates', 'email')->ignore($affiliate->id)],
            'phone' => ['required', 'regex:/^01[3-9]\d{8}$/', Rule::unique('affiliates', 'phone')->ignore($affiliate->id)],
            'address' => ['nullable', 'string', 'max:500'],
            'district' => ['nullable', 'string', 'max:60'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
        ], ['phone.regex' => 'Enter an 11-digit mobile number starting with 01.']);

        $oldAvatar = $affiliate->avatar;
        $affiliate->fill(['name' => trim($data['name']), 'email' => strtolower(trim($data['email'])), 'phone' => $data['phone']]);
        if ($request->hasFile('avatar')) {
            $affiliate->avatar = Media::store($request->file('avatar'), 'avatars');
        } elseif ($request->boolean('remove_avatar')) {
            $affiliate->avatar = null;
        }
        $affiliate->save();
        if ($affiliate->avatar !== $oldAvatar) {
            Media::delete($oldAvatar); // only after the new one is saved
        }

        $profile->update(['address' => $data['address'] ?? null, 'district' => $data['district'] ?? null]);
    }

    private function payment(Request $request, AffiliateProfile $profile): void
    {
        $method = $request->input('payout_method');
        $data = $request->validate([
            'payout_method' => ['nullable', Rule::in(['mfs', 'bank'])],
            'payout_provider' => ['required_with:payout_method', 'nullable', 'string', 'max:60', Rule::when($method === 'mfs', [Rule::in(AffiliateProfile::MFS_PROVIDERS)])],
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

    private function identity(Request $request, AffiliateProfile $profile): void
    {
        $data = $request->validate([
            'id_type' => ['nullable', Rule::in(array_keys(AffiliateProfile::ID_TYPES))],
            'id_number' => ['nullable', 'string', 'max:30'],
            'id_document' => ['nullable', 'file', 'mimes:'.implode(',', ProfileDetailsService::ID_FILE_TYPES), 'max:'.ProfileDetailsService::ID_FILE_KB],
        ], $this->details->messages());

        $profile->id_type = $data['id_type'] ?? null;
        $profile->id_number = filled($data['id_number'] ?? null) ? trim($data['id_number']) : null;
        $this->details->saveWithIdDocument($profile, $request->file('id_document'), 'affiliate');
    }

    private function work(Request $request, AffiliateProfile $profile): void
    {
        // empty link rows in the dialog are ignored
        $request->merge(['promo_links' => array_values(array_filter(array_map('trim', (array) $request->input('promo_links', [])), 'strlen'))]);
        $data = $request->validate([
            'work_plan' => ['nullable', 'string', 'max:3000'],
            'promo_links' => ['array', 'max:'.ProfileDetailsService::MAX_PROMO_LINKS],
            'promo_links.*' => ['distinct', 'string', 'max:255', 'url:http,https'],
        ], $this->details->messages());

        $profile->update([
            'work_plan' => filled($data['work_plan'] ?? null) ? trim($data['work_plan']) : null,
            'promo_links' => $data['promo_links'] ?: null,
        ]);
    }
}
