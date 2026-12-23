{{--
    Batches tab: the batches they lead or taught a class in (InstructorTeachingService::batches). A row opens the
    batch drawer: this instructor in that batch, loaded when opened (admin.instructors.batch).
--}}
@php
    $summary = $teaching['summary'];
    $tk = fn ($v) => 'Tk ' . number_format((float) $v, 2);
@endphp
<div x-data="{
        open: false, title: '', html: '', loading: false, failed: false,
        async view(url, title) {
            this.open = true; this.title = title; this.html = ''; this.failed = false; this.loading = true;
            try {
                const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (! res.ok) throw new Error(res.status);
                this.html = await res.text();
            } catch (e) { this.failed = true; }
            this.loading = false;
        },
     }">
    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-5 max-sm:[&>div]:p-3 max-sm:[&>div>span]:size-9 max-sm:[&>div:last-child]:col-span-2 max-sm:[&_p]:whitespace-normal">
        <x-admin.stat-card compact label="Batches" :value="$summary['batches']" icon="layers" hint="Lead or guest" />
        <x-admin.stat-card compact label="Running now" :value="$summary['running']" icon="activity" />
        <x-admin.stat-card compact label="Students taught" :value="$summary['students']" icon="users" hint="Different students" />
        <x-admin.stat-card compact label="Classes taught" :value="$summary['taught']" icon="video" hint="Recorded + live" />
        <x-admin.stat-card compact label="Live attendance" :value="$summary['attendance'] === null ? '—' : $summary['attendance'] . '%'" icon="check-circle" hint="In live classes" />
    </div>

    <x-admin.card title="Batches" :padded="false">
        @if ($teaching['batches']->isEmpty())
            <x-admin.empty-state icon="layers" title="No batches yet"
                message="Batches they lead, or where they teach a class, show up here." />
        @else
            <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                <x-slot:head>
                    <th>Batch</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Dates</th>
                    <th class="text-right!">Students</th>
                    <th>Their classes</th>
                    <th class="text-right!">Attendance</th>
                    <th class="text-right!">Earned</th>
                </x-slot:head>
                @foreach ($teaching['batches'] as $row)
                    @php($batch = $row['batch'])
                    <tr class="cursor-pointer hover:bg-slate-50"
                        @click="view(@js(route('admin.instructors.batch', [$instructor, $batch])), @js($batch->name))">
                        <td>
                            <p class="font-medium text-indigo-600">{{ $batch->name }}</p>
                            <p class="text-xs text-slate-500">{{ $batch->code }} · {{ $batch->course?->title ?? '—' }}</p>
                        </td>
                        <td>
                            @if ($row['lead'])
                                <x-admin.badge color="indigo">Lead</x-admin.badge>
                            @else
                                <x-admin.badge color="gray">Guest</x-admin.badge>
                            @endif
                        </td>
                        <td><x-admin.state-badge :status="$batch->status" /></td>
                        <td class="whitespace-nowrap text-slate-600">
                            {{ $batch->start_date?->format('d M Y') ?? '—' }} → {{ $batch->approx_end_date?->format('d M Y') ?? '—' }}
                        </td>
                        <td class="text-right tabular-nums">
                            {{ $row['students'] }}@if ($batch->seat_limit)<span class="text-slate-400"> / {{ $batch->seat_limit }}</span>@endif
                        </td>
                        <td class="whitespace-nowrap">
                            <p class="text-slate-900">{{ $row['taught'] }} taught <span class="text-slate-400">of {{ $row['classes'] }}</span></p>
                            <p class="text-xs text-slate-500">{{ $row['recorded'] }} recorded · {{ $row['live'] }} live</p>
                        </td>
                        <td class="text-right tabular-nums">
                            @if ($row['attendance'] === null)
                                <span class="text-slate-400">—</span>
                            @else
                                <span @class(['font-medium', 'text-emerald-700' => $row['attendance'] >= 75, 'text-amber-700' => $row['attendance'] >= 50 && $row['attendance'] < 75, 'text-red-600' => $row['attendance'] < 50])>{{ $row['attendance'] }}%</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-right tabular-nums font-medium text-slate-900">{{ $tk($row['earned']) }}</td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    <x-admin.drawer show="open" close="open = false" title="title" maxWidth="max-w-3xl">
        <div x-show="loading" class="space-y-3" aria-hidden="true">
            <div class="h-24 animate-pulse rounded-xl bg-white"></div>
            <div class="h-48 animate-pulse rounded-xl bg-white"></div>
        </div>
        <p x-show="failed" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">Couldn't load this batch. Close and try again.</p>
        <div x-show="! loading && ! failed" x-html="html"></div>
    </x-admin.drawer>
</div>
