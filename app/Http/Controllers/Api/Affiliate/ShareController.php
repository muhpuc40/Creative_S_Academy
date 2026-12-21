<?php

namespace App\Http\Controllers\Api\Affiliate;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\Course;
use App\Models\PaymentCombo;
use App\Models\PayoutSetting;
use App\Services\Payout\PaymentShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/affiliate/share : what the affiliate can share right now (the panel dashboard).
 * Combos on sale (soonest deadline first), then published courses (newest first), each with what
 * one full-price sale earns them (the program % of the price, same rounding as a real commission).
 * Not approved yet (or no ref code): approved=false and no items; the panel shows the program notice.
 */
class ShareController extends Controller
{
    private const MAX_COURSES = 24;

    public function show(Request $request, string $type): JsonResponse
    {
        /** @var Affiliate $affiliate */
        $affiliate = $request->user();
        $profile = $affiliate->profile;
        $settings = PayoutSetting::forAffiliates();
        $percent = (float) $settings->commission_percent;

        $approved = $affiliate->isActive() && $profile?->isApproved() && $profile->ref_code;
        $earn = fn (float $price) => $settings->is_active ? PaymentShareService::percentOf($price, $percent) : null;

        return response()->json([
            'approved' => (bool) $approved,
            'ref_code' => $approved ? $profile->ref_code : null,
            'program_active' => (bool) $settings->is_active,
            'commission_percent' => $percent,
            'items' => $approved ? [...$this->combos($earn), ...$this->courses($earn)] : [],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function combos(callable $earn): array
    {
        return PaymentCombo::query()->onSale()
            ->with('courses.currentPrice')
            ->orderBy('ends_at')->orderByDesc('id')
            ->get()
            ->map(function (PaymentCombo $combo) use ($earn) {
                $price = round($combo->finalPrice(), 2);
                $total = round($combo->coursesTotal(), 2);

                return [
                    'type' => 'combo',
                    'id' => $combo->id,
                    'title' => $combo->title,
                    'path' => '/combos/' . rawurlencode($combo->slug),
                    'thumbnail' => $combo->thumbnail_url,
                    'price' => $price,
                    'old_price' => $total > $price ? $total : null,
                    'earn' => $earn($price),
                    'course_count' => $combo->courses->count(),
                    'ends_at' => $combo->ends_at?->toIso8601String(),
                ];
            })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function courses(callable $earn): array
    {
        return Course::query()->published()
            ->whereHas('currentPrice')
            ->with('currentPrice')
            ->latest('id')
            ->limit(self::MAX_COURSES)
            ->get()
            ->map(function (Course $course) use ($earn) {
                $price = round($course->currentPrice->finalPrice(), 2);
                $actual = round((float) $course->currentPrice->actual_price, 2);

                return [
                    'type' => 'course',
                    'id' => $course->id,
                    'title' => $course->title,
                    'path' => '/courses/' . rawurlencode($course->slug),
                    'thumbnail' => $course->thumbnail_url,
                    'price' => $price,
                    'old_price' => $actual > $price ? $actual : null,
                    'earn' => $earn($price),
                    'course_count' => null,
                    'ends_at' => null,
                ];
            })->values()->all();
    }
}
