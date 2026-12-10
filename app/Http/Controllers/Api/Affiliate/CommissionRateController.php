<?php

namespace App\Http\Controllers\Api\Affiliate;

use App\Http\Controllers\Controller;
use App\Models\PayoutSetting;
use App\Services\Affiliate\AttributionService;
use Illuminate\Http\JsonResponse;

/** GET /api/v1/affiliate/commission-rate: the rules every affiliate earns under (the affiliate row of Payout > Settings). */
class CommissionRateController extends Controller
{
    public function show(string $type): JsonResponse
    {
        $settings = PayoutSetting::forAffiliates();

        return response()->json([
            'program_active' => $settings->is_active,
            'commission_percent' => (float) $settings->commission_percent,
            'cookie_days' => AttributionService::COOKIE_DAYS,
            'hold_days' => (int) $settings->hold_days,
            'min_payout_amount' => (float) $settings->min_payout_amount,
            'payout_day' => (int) $settings->payout_day,
            'payout_methods' => array_values($settings->payout_methods ?? []), // mfs | bank | cash
            'updated_at' => $settings->updated_at?->toIso8601String(),
        ]);
    }
}
