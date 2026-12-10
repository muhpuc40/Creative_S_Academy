<?php

namespace App\Http\Controllers\Api\Affiliate;

use App\Enums\AttributionStatus;
use App\Http\Controllers\Api\Affiliate\Concerns\ListsOwnData;
use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateClick;
use App\Models\PaymentCombo;
use App\Support\UserAgent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * GET /api/v1/affiliate/referrals?tab=clicks|signups&period=today|7d|30d|all&page=1
 * The affiliate's own clicks and sign-ups: cards (clicks, visitors, sign-ups, bought, conversion)
 * and one page of the chosen tab.
 * Never shows an IP, visitor token or phone; a student is "Rahim H." plus their email.
 */
class ReferralController extends Controller
{
    use ListsOwnData;

    public function index(Request $request, string $type): JsonResponse
    {
        $data = $request->validate([
            'tab' => ['nullable', 'in:clicks,signups'],
            'period' => ['nullable', 'in:' . implode(',', self::PERIODS)],
        ]);

        /** @var Affiliate $affiliate */
        $affiliate = $request->user();
        $since = $this->since($data['period'] ?? '30d');

        $clicks = $this->clicks($affiliate, $since);
        $signups = $this->signups($affiliate, $since);

        $visitors = (clone $clicks)->distinct()->count('visitor_token');
        $signupCount = (clone $signups)->count();

        $summary = [
            'clicks' => (clone $clicks)->count(),
            'visitors' => $visitors,
            'signups' => $signupCount,
            'bought' => (clone $signups)->where('status', AttributionStatus::Converted)->count(),
            'conversion_rate' => $visitors > 0 ? round($signupCount / $visitors * 100, 1) : 0.0, // sign-ups per 100 visitors
        ];

        if (($data['tab'] ?? 'clicks') === 'signups') {
            $rows = $signups->with(['student:id,name,email', 'click.course:id,title'])->latest()->latest('id')->paginate(self::PER_PAGE);
            $combos = $this->comboTitles($rows->getCollection()->pluck('click.landing_path'));
            $rows->through(fn (AffiliateAttribution $a) => $this->signupRow($a, $combos));
        } else {
            $rows = $clicks->with(['course:id,title', 'attribution:id,affiliate_click_id,status'])->latest()->latest('id')->paginate(self::PER_PAGE);
            $combos = $this->comboTitles($rows->getCollection()->pluck('landing_path'));
            $rows->through(fn (AffiliateClick $c) => $this->clickRow($c, $combos));
        }

        return response()->json([
            'summary' => $summary,
            'data' => $rows->items(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    private function clicks(Affiliate $affiliate, ?Carbon $since): Builder
    {
        return AffiliateClick::query()
            ->where('affiliate_id', $affiliate->id)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));
    }

    private function signups(Affiliate $affiliate, ?Carbon $since): Builder
    {
        return AffiliateAttribution::query()
            ->where('affiliate_id', $affiliate->id)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));
    }

    /** "/combos/web-pack" => "Web Pack" for the combo pages among these paths. */
    private function comboTitles(iterable $paths): array
    {
        $slugs = collect($paths)->filter(fn ($path) => is_string($path) && str_starts_with($path, '/combos/'))
            ->map(fn ($path) => substr($path, strlen('/combos/')))->unique()->values();

        return $slugs->isEmpty() ? [] : PaymentCombo::withTrashed()->whereIn('slug', $slugs)->pluck('title', 'slug')
            ->mapWithKeys(fn ($title, $slug) => ['/combos/' . $slug => $title])->all();
    }

    private function clickRow(AffiliateClick $click, array $combos): array
    {
        [$browser, $platform] = UserAgent::describe((string) $click->user_agent);

        return [
            'id' => $click->id,
            'clicked_at' => $click->created_at?->toIso8601String(),
            'page' => $this->pageTitle($click, $combos),
            'source' => $this->source($click->referer),
            'device' => $click->user_agent && $browser !== 'Unknown browser' ? "{$browser} · {$platform}" : 'Unknown device',
            'result' => match ($click->attribution?->status) {
                null => 'visited',
                AttributionStatus::Converted => 'bought',
                default => 'signed_up',
            },
        ];
    }

    private function signupRow(AffiliateAttribution $attribution, array $combos): array
    {
        $earning = $attribution->isActive(); // purchases inside the window still count
        $click = $attribution->click;

        return [
            'id' => $attribution->id,
            'signed_up_at' => $attribution->created_at?->toIso8601String(),
            'student' => $this->shortName($attribution->student?->name),
            'email' => $attribution->student?->email,
            'page' => $click ? $this->pageTitle($click, $combos) : null,
            'status' => match (true) {
                $attribution->status === AttributionStatus::Converted => 'bought',
                $earning => 'waiting',
                default => 'expired',
            },
            'days_left' => $earning ? max(1, (int) floor(now()->diffInHours($attribution->expires_at) / 24)) : null, // the last day counts as 1
        ];
    }

    /** Course title, combo title, "Home", or the path ("/courses"). */
    private function pageTitle(AffiliateClick $click, array $combos): string
    {
        if ($click->course) {
            return $click->course->title;
        }
        $path = $click->landing_path ?? ('/' . trim((string) parse_url((string) $click->landing_url, PHP_URL_PATH), '/'));

        return $combos[$path] ?? ($path === '/' ? 'Home' : $path);
    }

    /** Where the visitor clicked the link: "facebook.com", or "Direct" (typed, app, or no referrer). */
    private function source(?string $referer): string
    {
        $host = $referer ? parse_url($referer, PHP_URL_HOST) : null;

        return $host ? preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', strtolower($host)) : 'Direct';
    }
}
