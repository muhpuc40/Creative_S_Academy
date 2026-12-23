<?php

namespace App\Http\Controllers\Admin\People\Instructor;

use App\Http\Controllers\Admin\People\Concerns\EditsProfileCards;
use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Models\InstructorProfile;
use App\Services\People\ProfileDetailsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The edit dialogs on an instructor's Profile tab: the admin corrects one card at a time.
 *   personal      photo, name, email, mobile (the account) + address, district
 *   payment       payout method, provider / bank, branch, account, holder ("Not set" clears them)
 *   identity      ID type, number, and a new ID file (replaces the old one)
 *   professional  title and bio (on the instructor, as in their Settings) + company, experience, skills,
 *                 what they teach, links (on the profile)
 * Nothing beyond the account fields is required: the admin may fix one value. An instructor's profile row only
 * exists after their first save, so the first edit here creates it.
 */
class InstructorDetailsController extends Controller
{
    use EditsProfileCards;   // personal, payment, identity (the same for affiliates)

    public function __construct(private ProfileDetailsService $details) {}

    /** PATCH /people/instructors/{instructor}/details/{section} */
    public function update(Request $request, Instructor $instructor, string $section): RedirectResponse
    {
        $profile = $instructor->profile ?? $instructor->profile()->create([]);

        match ($section) {
            'personal' => $this->savePersonal($request, $instructor, $profile),
            'payment' => $this->savePayment($request, $profile),
            'identity' => $this->saveIdentity($request, $profile, 'instructor'),
            'professional' => $this->professional($request, $instructor, $profile),
        };

        return redirect()->to(route('admin.instructors.show', $instructor).'#profile')
            ->with('success', 'Saved.');
    }

    private function professional(Request $request, Instructor $instructor, InstructorProfile $profile): void
    {
        $url = ['string', 'max:255', 'url:http,https'];
        $data = $request->validate([
            'designation' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'company' => ['nullable', 'string', 'max:120'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'],
            'skills' => ['nullable', 'string', 'max:1000'],
            'teach_subjects' => ['nullable', 'string', 'max:1000'],
            'social_url' => ['nullable', ...$url],
            'portfolio_url' => ['nullable', ...$url],
            'demo_url' => ['nullable', ...$url],
        ], $this->details->messages());

        $instructor->update(['designation' => $this->text($data['designation'] ?? null), 'bio' => $this->text($data['bio'] ?? null)]);
        $profile->update([
            'company' => $this->text($data['company'] ?? null),
            'experience_years' => filled($data['experience_years'] ?? null) ? (int) $data['experience_years'] : null,
            ...collect(['skills', 'teach_subjects', 'social_url', 'portfolio_url', 'demo_url'])
                ->mapWithKeys(fn ($field) => [$field => $this->text($data[$field] ?? null)])->all(),
        ]);
    }
}
