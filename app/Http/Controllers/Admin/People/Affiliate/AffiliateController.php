<?php

namespace App\Http\Controllers\Admin\People\Affiliate;

use App\Enums\AffiliateStatus;
use App\Enums\AttributionStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\People\AffiliateRequest;
use App\Models\Affiliate;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateClick;
use App\Models\AffiliateCommission;
use App\Models\AffiliateProfile;
use App\Services\Notification\PanelNotifier;
use App\Services\Notification\WelcomeService;
use App\Support\Media;
use App\Support\PrivateFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * People > Affiliates: the list, add one (approved at once); approve / reject a sign-up, suspend / reactivate.
 * Each decision also reaches the affiliate: a bell message, and the welcome email once approved.
 */
class AffiliateController extends Controller
{
    public function __construct(private PanelNotifier $notifier)
    {
    }

    /** GET /people/affiliates */
    public function index(Request $request): View
    {
        $filter = $request->input('status');

        $profiles = AffiliateProfile::query()
            ->with(['affiliate:id,public_id,name,email,status', 'approvedBy:id,name'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . $request->input('q') . '%';
                $q->where('ref_code', 'like', $term)
                    ->orWhereHas('affiliate', fn($a) => $a->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($filter, fn($q) => $q->where('status', $filter))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.people.affiliates.index', [
            'profiles' => $profiles,
            'filter' => $filter,
        ]);
    }

    /**
     * GET /people/affiliates/{affiliate} - their page, in tabs:
     *   Profile    the Complete profile details (personal, work plan, payment, identity)
     *   Referrals  clicks / sign-ups numbers, the students they referred, and every link click
     *   Earnings   commission totals and the commissions, one per verified payment (same statuses as the affiliate panel)
     *   Action     program status, and the login account (suspend, sign out, password)
     */
    public function show(Affiliate $affiliate): View
    {
        $affiliate->load('profile');

        $clicks = AffiliateClick::where('affiliate_id', $affiliate->id);
        $signups = AffiliateAttribution::where('affiliate_id', $affiliate->id);
        $visitors = (clone $clicks)->distinct()->count('visitor_token');
        $signupCount = (clone $signups)->count();

        $commissions = AffiliateCommission::where('affiliate_id', $affiliate->id);
        $totals = (clone $commissions)->get(['id', 'status', 'amount', 'available_at'])
            ->groupBy(fn (AffiliateCommission $c) => $c->displayStatus())
            ->map(fn ($group) => (float) $group->sum('amount'));

        return view('admin.people.affiliates.show', [
            'affiliate' => $affiliate,
            'referrals' => [
                'clicks' => (clone $clicks)->count(),
                'visitors' => $visitors,
                'signups' => $signupCount,
                'bought' => (clone $signups)->where('status', AttributionStatus::Converted)->count(),
                'conversion' => $visitors > 0 ? round($signupCount / $visitors * 100, 1) : 0, // sign-ups per 100 visitors
            ],
            'signups' => $signups->with(['student:id,public_id,name,email', 'click.course:id,title'])
                ->latest()->latest('id')->paginate(15, ['*'], 'signups_page')->fragment('referrals'),
            'clickList' => $clicks->with(['course:id,title', 'attribution.student:id,public_id,name'])
                ->latest()->latest('id')->paginate(20, ['*'], 'clicks_page')->fragment('referrals'),
            'earnings' => [
                'sales' => (clone $commissions)->distinct()->count('affiliate_conversion_id'),   // courses sold
                'payments' => (clone $commissions)->count(),
                'total' => $totals->sum(),
                'on_hold' => $totals['on_hold'] ?? 0,
                'ready' => $totals['ready'] ?? 0,
                'requested' => $totals['requested'] ?? 0,   // in an open payout request
                'paid' => $totals['paid'] ?? 0,
            ],
            'commissions' => $commissions->with(['installment:id,title', 'conversion.student:id,public_id,name,email', 'conversion.order:id,order_no', 'conversion.orderItem.course:id,title'])
                ->latest()->latest('id')->paginate(15, ['*'], 'earnings_page')->fragment('earnings'),
            'devices' => $affiliate->devices()->active()->count(),
        ]);
    }

    /** GET /people/affiliates/{affiliate}/id-document */
    public function document(Affiliate $affiliate): BinaryFileResponse
    {
        return PrivateFile::response($affiliate->profile?->id_documents, 'id-document-'.$affiliate->name);
    }

    /** GET /people/affiliates/create */
    public function create(): View
    {
        return view('admin.people.affiliates.create');
    }

    /** POST /people/affiliates - approved, active and verified at once; gets the approved message + welcome email. */
    public function store(AffiliateRequest $request, WelcomeService $welcome): RedirectResponse
    {
        $affiliate = DB::transaction(function () use ($request) {
            $affiliate = new Affiliate($request->safe()->only(['name', 'email', 'phone', 'password']));
            $affiliate->forceFill(['status' => UserStatus::Active, 'verified_at' => now(), 'verified_channel' => 'admin']);
            if ($request->hasFile('avatar')) {
                $affiliate->avatar = Media::store($request->file('avatar'), 'avatars');
            }
            $affiliate->save();

            AffiliateProfile::create([
                'affiliate_id' => $affiliate->id,
                'ref_code' => $request->validated('ref_code') ?? AffiliateProfile::newRefCode($affiliate->name),
                'status' => AffiliateStatus::Approved,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            return $affiliate;
        });
        $welcome->approved($affiliate, byAdmin: true);

        return redirect()->route('admin.affiliates.index')->with('success', 'Affiliate added. They got a welcome email.');
    }

    /** PATCH /people/affiliates/{affiliate}/approve - only a pending affiliate can be approved. */
    public function approve(Request $request, Affiliate $affiliate, WelcomeService $welcome): RedirectResponse
    {
        $profile = $affiliate->profile()->firstOrFail();
        if ($profile->status !== AffiliateStatus::Pending) {
            return back()->with('error', 'Only a pending affiliate can be approved.');
        }

        $profile->update([
            'status' => AffiliateStatus::Approved,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);
        $welcome->approved($affiliate);

        return back()->with('success', 'Affiliate approved.');
    }

    /** PATCH /people/affiliates/{affiliate}/reject - only a pending affiliate can be rejected. */
    public function reject(Request $request, Affiliate $affiliate): RedirectResponse
    {
        $profile = $affiliate->profile()->firstOrFail();
        if ($profile->status !== AffiliateStatus::Pending) {
            return back()->with('error', 'Only a pending affiliate can be rejected.');
        }

        $profile->update([
            'status' => AffiliateStatus::Rejected,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);
        rescue(fn() => $this->notifier->rejected($affiliate));

        return back()->with('success', 'Affiliate rejected.');
    }

    /** PATCH /people/affiliates/{affiliate}/suspend - only an approved affiliate can be suspended. */
    public function suspend(Affiliate $affiliate): RedirectResponse
    {
        $profile = $affiliate->profile()->firstOrFail();
        if ($profile->status !== AffiliateStatus::Approved) {
            return back()->with('error', 'Only an approved affiliate can be suspended.');
        }

        $profile->update(['status' => AffiliateStatus::Suspended]);
        rescue(fn() => $this->notifier->suspended($affiliate));

        return back()->with('success', 'Affiliate suspended.');
    }

    /** PATCH /people/affiliates/{affiliate}/reactivate - only a suspended affiliate can be reactivated. */
    public function reactivate(Affiliate $affiliate): RedirectResponse
    {
        $profile = $affiliate->profile()->firstOrFail();
        if ($profile->status !== AffiliateStatus::Suspended) {
            return back()->with('error', 'Only a suspended affiliate can be reactivated.');
        }

        $profile->update(['status' => AffiliateStatus::Approved]);
        rescue(fn() => $this->notifier->reactivated($affiliate));

        return back()->with('success', 'Affiliate reactivated.');
    }
}
