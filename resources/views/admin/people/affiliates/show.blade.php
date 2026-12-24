@php
    $profile = $affiliate->profile ?? new \App\Models\AffiliateProfile();
    $state = $affiliate->status === \App\Enums\UserStatus::Suspended ? 'account suspended' : ($profile->status->value ?? 'pending');
    $color = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'suspended' => 'gray', 'account suspended' => 'gray'][$state];
    // More tabs later: add [label, count or null] here and a matching partial below.
    $tabList = [
        'profile' => ['Profile', null],
        'referrals' => ['Referrals', $referrals['signups']],
        'earnings' => ['Earnings', $commissions->total()],
        'payouts' => ['Payouts', $payouts->total()],
        'action' => ['Action', null],
    ];
@endphp
<x-admin.layout :title="$affiliate->name">
    <div x-data="{
            tab: 'profile',
            edit: {{ \Illuminate\Support\Js::from($errors->any() ? old('_section') : null) }},   // which Profile card's edit dialog is open
            tabs: {{ \Illuminate\Support\Js::from(array_keys($tabList)) }},
            init() {
                let t = location.hash.slice(1);
                if (! this.tabs.includes(t)) { try { t = sessionStorage.getItem('affiliateTab{{ $affiliate->id }}'); } catch (e) { t = null; } }
                this.tab = this.edit ? 'profile' : (this.tabs.includes(t) ? t : 'profile');
            },
            go(t) { this.tab = t; history.replaceState(null, '', '#' + t); try { sessionStorage.setItem('affiliateTab{{ $affiliate->id }}', t); } catch (e) {} },
         }">

        <x-admin.page-header inline :title="$affiliate->name" :description="$affiliate->email . ($affiliate->phone ? ' · ' . $affiliate->phone : '')">
            <x-slot:badges>
                <x-admin.badge :color="$color">{{ ucfirst($state) }}</x-admin.badge>
                @if ($profile->isComplete())
                    <x-admin.badge color="green">Profile complete</x-admin.badge>
                @else
                    <x-admin.badge color="amber">Incomplete profile</x-admin.badge>
                @endif
            </x-slot:badges>
            <x-admin.button :href="route('admin.affiliates.index')" variant="secondary">
                <x-admin.icon name="arrow-left" class="size-4" /> Back
            </x-admin.button>
        </x-admin.page-header>

        <div class="mb-6 border-b border-slate-200">
            <nav class="-mb-px flex gap-6 overflow-x-auto [scrollbar-width:none]" aria-label="Affiliate sections"
                x-effect="const el = $el.querySelector(`[data-tab=${tab}]`); $nextTick(() => $el.scrollTo({ left: el.offsetLeft - $el.offsetLeft - 16 }))">
                @foreach ($tabList as $key => [$label, $count])
                    <button type="button" data-tab="{{ $key }}" @click="go('{{ $key }}')"
                        :class="tab === '{{ $key }}' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'"
                        class="flex items-center gap-2 whitespace-nowrap border-b-2 px-1 pb-3 text-sm font-medium transition">
                        {{ $label }}
                        @if ($count !== null)
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ $count }}</span>
                        @endif
                    </button>
                @endforeach
            </nav>
        </div>

        <div x-show="tab === 'profile'" x-cloak>@include('admin.people.affiliates.partials.profile')</div>
        <div x-show="tab === 'referrals'" x-cloak>@include('admin.people.affiliates.partials.referrals')</div>
        <div x-show="tab === 'earnings'" x-cloak>@include('admin.people.affiliates.partials.earnings')</div>
        <div x-show="tab === 'payouts'" x-cloak>@include('admin.people.partials.payouts', ['type' => 'affiliate'])</div>
        <div x-show="tab === 'action'" x-cloak>@include('admin.people.affiliates.partials.action')</div>
    </div>
</x-admin.layout>
