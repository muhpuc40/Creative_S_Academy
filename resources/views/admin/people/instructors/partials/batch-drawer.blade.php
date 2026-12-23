{{--
    The Batches tab drawer (loaded into it): this instructor in one batch. From InstructorTeachingService::batch:
    $batch, $lead, $students, $done / $total (the whole batch's classes), $classes (theirs), $earnings (their
    settlement shares from this batch). Exams and assignments belong to the batch, so they're only on the batch page.
--}}
@php
    $tk = fn ($v) => 'Tk ' . number_format((float) $v, 2);
    $pct = fn ($part, $whole) => $whole > 0 ? (int) round($part / $whole * 100) : null;
    $progress = $pct($done, $total) ?? 0;
@endphp
<div class="space-y-5">
    {{-- Summary --}}
    <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-900/5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs text-slate-500">{{ $batch->code }}</p>
                <p class="font-semibold text-slate-900">{{ $batch->course?->title ?? '—' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-admin.badge :color="$lead ? 'indigo' : 'gray'">{{ $lead ? 'Lead' : 'Guest' }}</x-admin.badge>
                <x-admin.state-badge :status="$batch->status" />
            </div>
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3">
            <div>
                <dt class="text-xs text-slate-500">Dates</dt>
                <dd class="mt-0.5 text-slate-900">{{ $batch->start_date?->format('d M Y') ?? '—' }} → {{ $batch->approx_end_date?->format('d M Y') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">Students</dt>
                <dd class="mt-0.5 text-slate-900">{{ $students }}@if ($batch->seat_limit)<span class="text-slate-400"> / {{ $batch->seat_limit }} seats</span>@endif</dd>
            </div>
            <div class="col-span-2 sm:col-span-1">
                <dt class="text-xs text-slate-500">Batch progress</dt>
                <dd class="mt-1.5 flex items-center gap-2">
                    <span class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-indigo-500" style="width: {{ $progress }}%"></span></span>
                    <span class="text-xs text-slate-600">{{ $done }} of {{ $total }} classes</span>
                </dd>
            </div>
        </dl>
        <div class="mt-4 border-t border-slate-100 pt-4">
            <a href="{{ route('admin.batches.show', $batch) }}" class="inline-flex items-center gap-1 text-sm font-medium text-indigo-600 hover:underline">
                Open batch <x-admin.icon name="external-link" class="size-3.5" />
            </a>
        </div>
    </section>

    {{-- Their classes in this batch --}}
    <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-900/5">
        <h4 class="border-b border-slate-100 px-5 py-3 font-semibold text-slate-900">Their classes ({{ $classes->count() }})</h4>
        @if ($classes->isEmpty())
            <p class="px-5 py-4 text-slate-500">They lead this batch but no class is set for them yet.</p>
        @else
            <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                <x-slot:head><th>When</th><th>Class</th><th>Status</th><th class="text-right!">Attendance</th></x-slot:head>
                @foreach ($classes as ['class' => $class, 'live' => $live, 'attendance' => $att])
                    <tr>
                        <td class="whitespace-nowrap">
                            <p class="text-slate-900">{{ $class->class_start_time->format('d M Y') }}</p>
                            <p class="text-xs text-slate-500">{{ $class->class_start_time->format('h:i A') }} · {{ $class->duration_minutes }} min</p>
                        </td>
                        <td class="max-sm:min-w-52 max-sm:whitespace-normal!">
                            <p class="text-slate-900">{{ $class->item?->module?->title ?? '—' }}</p>
                            <p class="text-xs text-slate-500">
                                {{ $class->item?->content?->name ?? \Illuminate\Support\Str::limit((string) $class->item?->objective, 40) ?: '—' }}
                                · {{ $live ? 'Live' : 'Recorded' }}
                                @if ($live && $class->liveInfo?->recording_content_id) · recording added @endif
                            </p>
                        </td>
                        <td><x-admin.state-badge :status="$class->status" /></td>
                        <td class="whitespace-nowrap text-right tabular-nums">
                            @if ($att && $att['possible'] > 0)
                                {{ $att['attended'] }} / {{ $att['possible'] }} <span class="text-slate-500">({{ $pct($att['attended'], $att['possible']) }}%)</span>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </section>

    {{-- Their money from this batch --}}
    <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-900/5">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
            <h4 class="font-semibold text-slate-900">Earned from this batch</h4>
            <span class="font-semibold text-slate-900">{{ $tk($earnings->sum('amount')) }}</span>
        </div>
        @if ($earnings->isEmpty())
            <p class="px-5 py-4 text-slate-500">No settlement from this batch's Instructor fund has given them a share yet.</p>
        @else
            <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                <x-slot:head><th>Settled</th><th>Classes counted</th><th>Note</th><th class="text-right!">Amount</th></x-slot:head>
                @foreach ($earnings as $earning)
                    <tr>
                        <td class="whitespace-nowrap">
                            <p class="text-slate-900">{{ $earning->settlement?->created_at?->format('d M Y') ?? '—' }}</p>
                            @if ($earning->settlement?->settledBy)<p class="text-xs text-slate-500">by {{ $earning->settlement->settledBy->name }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap">{{ $earning->recorded_count }} recorded · {{ $earning->live_count }} live</td>
                        <td class="text-slate-600 max-sm:min-w-44 max-sm:whitespace-normal!">{{ $earning->settlement?->note ?? '—' }}</td>
                        <td class="whitespace-nowrap text-right tabular-nums font-medium text-slate-900">{{ $tk($earning->amount) }}</td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </section>
</div>
