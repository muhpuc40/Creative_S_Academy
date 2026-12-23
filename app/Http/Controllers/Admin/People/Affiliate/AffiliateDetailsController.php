<?php

namespace App\Http\Controllers\Admin\People\Affiliate;

use App\Http\Controllers\Admin\People\Concerns\EditsProfileCards;
use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Services\People\ProfileDetailsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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
    use EditsProfileCards;   // personal, payment, identity (the same for instructors)

    public function __construct(private ProfileDetailsService $details) {}

    /** PATCH /people/affiliates/{affiliate}/details/{section} */
    public function update(Request $request, Affiliate $affiliate, string $section): RedirectResponse
    {
        $profile = $affiliate->profile;
        abort_unless($profile, 404);

        match ($section) {
            'personal' => $this->savePersonal($request, $affiliate, $profile),
            'payment' => $this->savePayment($request, $profile),
            'identity' => $this->saveIdentity($request, $profile, 'affiliate'),
            'work' => $this->work($request, $profile),
        };

        return redirect()->to(route('admin.affiliates.show', $affiliate).'#profile')
            ->with('success', 'Saved.');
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
