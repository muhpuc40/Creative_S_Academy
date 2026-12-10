<?php

namespace App\Http\Controllers\Admin\Payout;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PayoutSettingRequest;
use App\Models\PayoutSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Payout > Settings: the affiliate and instructor rows on one page; the admin's share is what's left. */
class PayoutSettingController extends Controller
{
    /** GET /payout/settings */
    public function edit(): View
    {
        return view('admin.payout.settings', [
            'affiliate' => PayoutSetting::forAffiliates()->load('updatedBy'),
            'instructor' => PayoutSetting::forInstructors()->load('updatedBy'),
        ]);
    }

    /** PUT /payout/settings */
    public function update(PayoutSettingRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            foreach (['affiliate' => PayoutSetting::forAffiliates(), 'instructor' => PayoutSetting::forInstructors()] as $type => $row) {
                $row->update($request->validated($type) + ['updated_by' => $request->user()->id]);
            }
        });

        return back()->with('success', 'Payout settings saved.');
    }
}
