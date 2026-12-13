@php
    $tabList = [
        'profile' => ['Profile', null],
        'enrollments' => ['Enrollments', $student->enrollments->count()],
        'orders' => ['Orders', $student->orders->count()],
        'payments' => ['Payments', $student->payments->count()],
        'action' => ['Action', null],
    ];
@endphp
<x-admin.layout :title="$student->name">
    <div x-data="{
            tab: 'profile',
            tabs: {{ \Illuminate\Support\Js::from(array_keys($tabList)) }},
            init() {
                let t = location.hash.slice(1);
                if (! this.tabs.includes(t)) { try { t = sessionStorage.getItem('studentTab{{ $student->id }}'); } catch (e) { t = null; } }
                this.tab = this.tabs.includes(t) ? t : 'profile';
            },
            go(t) { this.tab = t; history.replaceState(null, '', '#' + t); try { sessionStorage.setItem('studentTab{{ $student->id }}', t); } catch (e) {} },
         }">

        <x-admin.page-header :title="$student->name" :description="$student->email . ' · ' . $student->phone">
            <x-admin.button :href="route('admin.students.index')" variant="secondary">
                <x-admin.icon name="arrow-left" class="size-4" /> Back
            </x-admin.button>
            @if ($student->isActive())
                <x-admin.button :href="route('admin.orders.create', ['student' => $student->public_id])">
                    <x-admin.icon name="plus" class="size-4" /> New order
                </x-admin.button>
            @endif
        </x-admin.page-header>

        <div class="mb-6 border-b border-slate-200">
            <nav class="-mb-px flex gap-6 overflow-x-auto" aria-label="Student sections">
                @foreach ($tabList as $key => [$label, $count])
                    <button type="button" @click="go('{{ $key }}')"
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

        <div x-show="tab === 'profile'" x-cloak>@include('admin.people.students.partials.profile')</div>
        <div x-show="tab === 'enrollments'" x-cloak>@include('admin.people.students.partials.enrollments')</div>
        <div x-show="tab === 'orders'" x-cloak>@include('admin.people.students.partials.orders')</div>
        <div x-show="tab === 'payments'" x-cloak>@include('admin.people.students.partials.payments')</div>
        <div x-show="tab === 'action'" x-cloak>
            @include('admin.people.partials.actions', ['user' => $student, 'routes' => 'admin.students', 'devices' => $devices])
        </div>
    </div>
</x-admin.layout>
