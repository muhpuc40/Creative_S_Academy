@php
    $profile = $instructor->profile ?? new \App\Models\InstructorProfile();
    $state = $instructor->status === \App\Enums\UserStatus::Suspended ? 'suspended' : $instructor->approval_status->value;
    $color = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'suspended' => 'gray'][$state];
    // More tabs later: add [label, count or null] here and a matching partial below.
    $tabList = [
        'profile' => ['Profile', null],
        'batches' => ['Batches', $teaching['summary']['batches']],
        'earnings' => ['Earnings', $earnings->total()],
        'payouts' => ['Payouts', $payouts->total()],
        'action' => ['Action', null],
    ];
@endphp
<x-admin.layout :title="$instructor->name">
    <div x-data="{
            tab: 'profile',
            edit: {{ \Illuminate\Support\Js::from($errors->any() ? old('_section') : null) }},   // which Profile card's edit dialog is open
            tabs: {{ \Illuminate\Support\Js::from(array_keys($tabList)) }},
            init() {
                let t = location.hash.slice(1);
                if (! this.tabs.includes(t)) { try { t = sessionStorage.getItem('instructorTab{{ $instructor->id }}'); } catch (e) { t = null; } }
                this.tab = this.edit ? 'profile' : (this.tabs.includes(t) ? t : 'profile');
            },
            go(t) { this.tab = t; history.replaceState(null, '', '#' + t); try { sessionStorage.setItem('instructorTab{{ $instructor->id }}', t); } catch (e) {} },
         }">

        <x-admin.page-header inline :title="$instructor->name" :description="$instructor->email . ($instructor->phone ? ' · ' . $instructor->phone : '')">
            <x-slot:badges>
                <x-admin.badge :color="$color">{{ ucfirst($state) }}</x-admin.badge>
                @if ($instructor->isProfileComplete())
                    <x-admin.badge color="green">Profile complete</x-admin.badge>
                @else
                    <x-admin.badge color="amber">Incomplete profile</x-admin.badge>
                @endif
            </x-slot:badges>
            <x-admin.button :href="route('admin.instructors.index')" variant="secondary">
                <x-admin.icon name="arrow-left" class="size-4" /> Back
            </x-admin.button>
        </x-admin.page-header>

        <div class="mb-6 border-b border-slate-200">
            <nav class="-mb-px flex gap-6 overflow-x-auto [scrollbar-width:none]" aria-label="Instructor sections"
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

        <div x-show="tab === 'profile'" x-cloak>@include('admin.people.instructors.partials.profile')</div>
        <div x-show="tab === 'batches'" x-cloak>@include('admin.people.instructors.partials.batches')</div>
        <div x-show="tab === 'earnings'" x-cloak>@include('admin.people.instructors.partials.earnings')</div>
        <div x-show="tab === 'payouts'" x-cloak>@include('admin.people.partials.payouts', ['type' => 'instructor'])</div>
        <div x-show="tab === 'action'" x-cloak>@include('admin.people.instructors.partials.action')</div>
    </div>
</x-admin.layout>
