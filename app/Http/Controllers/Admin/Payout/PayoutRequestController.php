<?php

namespace App\Http\Controllers\Admin\Payout;

use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\AffiliatePayout;
use App\Models\AffiliateProfile;
use App\Models\InstructorPayout;
use App\Models\InstructorProfile;
use App\Services\Payout\PayoutService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Sales > Payouts: the payout requests of affiliates and instructors in one list, and the page of one request,
 * where the admin marks it as paid or rejects it (PayoutDecisionController).
 */
class PayoutRequestController extends Controller
{
    /** GET /payout/requests?status=requested&type=&q= - waiting ones by default, the longest waiting first. */
    public function index(Request $request): View
    {
        // no status in the url = waiting; an empty one = any status
        $status = $request->has('status') ? (PayoutStatus::tryFrom((string) $request->query('status'))?->value ?? '') : PayoutStatus::Requested->value;
        $type = in_array($request->query('type'), ['affiliate', 'instructor'], true) ? $request->query('type') : '';
        $term = trim((string) $request->query('q'));

        $payouts = DB::query()->fromSub($this->requests('affiliate')->unionAll($this->requests('instructor')), 'payouts')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")->orWhere('trx_id', 'like', "%{$term}%")))
            ->orderBy('requested_at', $status === PayoutStatus::Requested->value ? 'asc' : 'desc')
            ->orderBy('type')->orderBy('id')
            ->paginate(15)->withQueryString();

        return view('admin.payout.requests.index', ['payouts' => $payouts, 'status' => $status, 'type' => $type]);
    }

    /** GET /payout/requests/{type}/{payout} */
    public function show(string $type, int $payout, PayoutService $payouts): View
    {
        $model = $type === 'affiliate' ? AffiliatePayout::class : InstructorPayout::class;
        $payout = $model::with(['paidBy:id,name', 'rejectedBy:id,name'])->findOrFail($payout);
        $owner = $payout->owner();

        return view('admin.payout.requests.show', [
            'type' => $type,
            'payout' => $payout,
            'owner' => $owner,
            'details' => $owner->profile ?? ($type === 'affiliate' ? new AffiliateProfile() : new InstructorProfile()),
            'money' => $payouts->summary($owner),
        ]);
    }

    /** One side's requests, in the columns both share. The account: the one it was paid to, or theirs now while it waits. */
    private function requests(string $type): Builder
    {
        return DB::table("{$type}_payouts as p")
            ->join("{$type}s as u", 'u.id', '=', "p.{$type}_id")
            ->leftJoin("{$type}_profiles as d", "d.{$type}_id", '=', 'u.id')
            ->select('p.id', 'p.status', 'p.amount', 'p.requested_at', 'p.trx_id', 'u.name', 'u.email', 'u.phone')
            ->selectRaw("'{$type}' as type")
            ->selectRaw("case when p.status = 'requested' then d.payout_provider else p.payout_provider end as provider")
            ->selectRaw("case when p.status = 'requested' then d.payout_account else p.payout_account end as account");
    }
}
