<?php

namespace App\Http\Controllers\Api\Affiliate;

use App\Enums\AttributionStatus;
use App\Http\Controllers\Api\Affiliate\Concerns\ListsOwnData;
use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateClick;
use App\Models\Course;
use App\Models\PaymentCombo;
use App\Support\UserAgent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * GET /api/v1/affiliate/referrals?tab=clicks|signups&period=today|7d|30d|all&landing=...&page=1
 *   landing: home | course:{slug} | combo:{slug} | other (empty = every page)
 * The affiliate's own clicks and sign-ups: cards (clicks, visitors, sign-ups, bought, conversion),
 * the pages their link was opened on (for the filter) and one page of the chosen tab.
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
            'landing' => ['nullable', 'string', 'max:220'],
        ]);

        /** @var Affiliate $affiliate */
        $affiliate = $request->user();
        $since = $this->since($data['period'] ?? '30d');
        $landing = $this->landingFilter($data['landing'] ?? null);

        $clicks = $this->clicks($affiliate, $since, $landing);
        $signups = $this->signups($affiliate, $since, $landing);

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
            'pages' => $this->pages($affiliate),
            'data' => $rows->items(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    /**
     * The "page" filter as a where-clause on affiliate_clicks, or null for every page.
     *   home -> "/"   course:{slug} -> that course   combo:{slug} -> "/combos/{slug}"
     *   other -> everything else (courses list, checkout, ...). Anything unknown matches nothing.
     */
    private function landingFilter(?string $landing): ?\Closure
    {
        if ($landing === null || $landing === '') {
            return null;
        }

        [$kind, $slug] = array_pad(explode(':', $landing, 2), 2, '');

        return match ($kind) {
            'home' => fn ($q) => $q->where('landing_path', '/'),
            'course' => fn ($q) => $q->where('course_list_id', Course::where('slug', $slug)->value('id') ?? 0),
            'combo' => fn ($q) => $q->whereNull('course_list_id')->where('landing_path', '/combos/' . $slug),
            'other' => fn ($q) => $q->whereNull('course_list_id')->where(fn ($p) => $p->whereNull('landing_path')
                ->orWhere(fn ($r) => $r->where('landing_path', '!=', '/')->where('landing_path', 'not like', '/combos/%'))),
            default => fn ($q) => $q->whereRaw('1 = 0'),
        };
    }

    private function clicks(Affiliate $affiliate, ?Carbon $since, ?\Closure $landing): Builder
    {
        return AffiliateClick::query()
            ->where('affiliate_id', $affiliate->id)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->when($landing !== null, fn ($q) => $landing($q)); // not when($landing, ...): when() calls a Closure as its condition
    }

    private function signups(Affiliate $affiliate, ?Carbon $since, ?\Closure $landing): Builder
    {
        return AffiliateAttribution::query()
            ->where('affiliate_id', $affiliate->id)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->when($landing !== null, fn ($q) => $q->whereHas('click', $landing));
    }

    /**
     * Pages the link was ever opened on, for the filter:
     * Home, each course, each combo, then "Other pages". Only what has clicks.
     *
     * @return list<array{value: string, title: string, group: string|null}>
     */
    private function pages(Affiliate $affiliate): array
    {
        $mine = fn () => AffiliateClick::where('affiliate_id', $affiliate->id);
        $pages = [];

        if ($mine()->where('landing_path', '/')->exists()) {
            $pages[] = ['value' => 'home', 'title' => 'Home', 'group' => null];
        }

        $courseIds = $mine()->whereNotNull('course_list_id')->distinct()->pluck('course_list_id');
        foreach (Course::withTrashed()->whereIn('id', $courseIds)->orderBy('title')->get(['title', 'slug']) as $course) {
            $pages[] = ['value' => 'course:' . $course->slug, 'title' => $course->title, 'group' => 'Courses'];
        }

        $comboPaths = $mine()->whereNull('course_list_id')->where('landing_path', 'like', '/combos/%')->distinct()->pluck('landing_path');
        $titles = $this->comboTitles($comboPaths);
        foreach ($comboPaths->sortBy(fn ($path) => $titles[$path] ?? $path) as $path) {
            $pages[] = ['value' => 'combo:' . substr($path, strlen('/combos/')), 'title' => $titles[$path] ?? $path, 'group' => 'Combos'];
        }

        if ($this->landingFilter('other')($mine())->exists()) {
            $pages[] = ['value' => 'other', 'title' => 'Other pages', 'group' => null];
        }

        return $pages;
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
