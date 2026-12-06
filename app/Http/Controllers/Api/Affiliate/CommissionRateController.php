<?php

namespace App\Http\Controllers\Api\Affiliate;

use App\Http\Controllers\Controller;
use App\Models\AffiliateSetting;
use Illuminate\Http\JsonResponse;

/** GET /api/v1/affiliate/commission-rate: the program rules every affiliate earns under (AffiliateSetting). */
class CommissionRateController extends Controller
{
    public function show(string $type): JsonResponse
    {
        $settings = AffiliateSetting::current();

        return response()->json([
            'program_active' => $settings->is_active,
            'commission_type' => $settings->commission_type->value, // percent | flat
            'commission_value' => (float) $settings->commission_value,
            'cookie_days' => (int) $settings->cookie_days,
            'hold_days' => (int) $settings->hold_days,
            'min_payout_amount' => (float) $settings->min_payout_amount,
            'payout_day' => (int) $settings->payout_day,
            'updated_at' => $settings->updated_at?->toIso8601String(),
        ]);
    }
}
