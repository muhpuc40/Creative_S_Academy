{{-- One student in one batch. See Admin\Batch\EnrollmentController. --}}
@php
    $student = $enrollment->student;
    $typeLabels = ['recorded' => 'Video', 'live' => 'Live class', 'exam' => 'Exam', 'assignment' => 'Assignment', 'resources' => 'Resource'];
    $viaLabels = ['marked' => 'Marked done', 'attended' => 'Attended', 'recording' => 'Watched recording', 'opened' => 'Opened', 'submitted' => 'Submitted'];
    $statusColors = ['present' => 'green', 'late' => 'amber', 'excused' => 'blue', 'absent' => 'red', 'ongoing' => 'gray'];
    $marks = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    $expires = $enrollment->access_expires_at;
    $installments = $enrollment->orderItem?->installments ?? collect();
    $assignments = $work->where('type', 'assignment');
    $exams = $work->where('type', 'exam');
@endphp
<x-admin.layout :title="($student?->name ?? 'Student').' · '.($enrollment->batch?->name ?? 'Batch')">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-x-3 gap-y-1 sm:flex-nowrap sm:gap-3">
        <div class="contents min-w-0 sm:block">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-2 sm:gap-3">
                <h1 class="text-2xl font-semibold text-slate-900">{{ $student?->name ?? 'Student removed' }}</h1>
                @if ($enrollment->completed_at)
                    <x-admin.badge color="green">Completed {{ $enrollment->completed_at->format('d M Y') }}</x-admin.badge>
                @endif
            </div>
            <p class="order-last mt-1 basis-full text-sm text-slate-500">
                {{ $enrollment->course?->title ?? 'Course removed' }} · {{ $enrollment->batch?->name }}
                · Enrolled {{ $enrollment->enrolled_at?->format('d M Y') }}
                @if ($enrollment->last_activity_at) · Last active {{ $enrollment->last_activity_at->diffForHumans() }} @endif
            </p>
        </div>
        <x-admin.back-button :fallback="$enrollment->batch ? route('admin.batches.show', $enrollment->batch).'#students' : route('admin.batches.index')" class="shrink-0" />
    </div>

    @if ($errors->any())
        <x-admin.alert type="error" class="mb-6">{{ $errors->first() }}</x-admin.alert>
    @endif

    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4 max-sm:[&>div]:gap-3 max-sm:[&>div]:p-3 max-sm:[&>div>span]:size-9 max-sm:[&_p]:whitespace-normal max-sm:[&_p.font-semibold]:text-xl">
        <x-admin.stat-card label="Progress" :value="$marks($enrollment->progress_percent).'%'" icon="activity" />
        <x-admin.stat-card label="Attendance" :value="$attendancePercent === null ? '—' : $attendancePercent.'%'" icon="video"
            :hint="$classes->count() ? $classes->whereIn('status', ['present', 'late'])->count().' of '.$classes->whereNotIn('status', ['excused', 'ongoing'])->count().' classes' : 'No class held yet'" />
        <x-admin.stat-card label="Submitted" :value="$assignments->filter(fn ($r) => $r['result']?->submitted_at)->count().' / '.$assignments->count()" icon="file"
            :hint="'assignments · exams '.$exams->filter(fn ($r) => $r['result']?->submitted_at)->count().' / '.$exams->count()" />
        <x-admin.stat-card label="Access" :value="$expires ? ($expires->isFuture() ? 'Until '.$expires->format('d M Y') : 'Ended') : 'No limit'" icon="clock"
            :hint="$expires && ! $expires->isFuture() ? 'on '.$expires->format('d M Y') : ($expires ? $expires->diffForHumans(['parts' => 2]) : null)" />
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- progress, module by module --}}
            <x-admin.card title="Progress">
                @if ($stages->count() > 1)
                    <x-slot:actions>
                        <x-admin.button type="button" size="sm" variant="ghost" @click="$dispatch('stages-toggle', true)">Expand all</x-admin.button>
                        <x-admin.button type="button" size="sm" variant="ghost" @click="$dispatch('stages-toggle', false)">Collapse all</x-admin.button>
                    </x-slot:actions>
                @endif
                <p class="mb-4 text-sm text-slate-500">
                    Excuse an item the student can't do: it leaves their progress count.
                </p>
                <div class="space-y-4">
                    @forelse ($stages as $stage)
                        @php
                            $stageDone = $stage['modules']->sum(fn ($b) => $b['tally']['done']);
                            $stageTotal = $stage['modules']->sum(fn ($b) => $b['tally']['total']);
                        @endphp
                        <section x-data="{ open: true }" @stages-toggle.window="open = $event.detail" class="rounded-xl ring-1 ring-slate-200">
                            <button type="button" @click="open = ! open" :aria-expanded="open.toString()"
                                class="flex w-full items-center justify-between gap-3 rounded-xl px-4 py-3 text-left max-sm:flex-wrap max-sm:gap-y-0.5 max-sm:px-3 transition hover:bg-slate-50">
                                <span class="flex min-w-0 items-center gap-2">
                                    <x-admin.icon name="chevron-down" class="size-4 shrink-0 text-slate-400 transition-transform" ::class="open ? '' : '-rotate-90'" />
                                    <span class="truncate text-sm font-semibold text-slate-900">{{ $stage['stage']->title }}</span>
                                </span>
                                <span class="shrink-0 text-xs text-slate-500 max-sm:pl-6">{{ $stage['modules']->count() }} {{ str('module')->plural($stage['modules']->count()) }} · {{ $stageDone }} / {{ $stageTotal }} done</span>
                            </button>
                            <div x-show="open" x-transition.opacity class="space-y-4 border-t border-slate-100 p-4 max-sm:p-2">
                                @foreach ($stage['modules'] as $block)
                                    @php $t = $block['tally']; $pct = $t['total'] ? round($t['done'] / $t['total'] * 100) : 0; @endphp
                                    <div class="rounded-lg ring-1 ring-slate-200">
                                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 bg-slate-50 px-4 py-2.5 max-sm:px-3">
                                            <p class="font-medium text-slate-900">{{ $block['module']->title }}</p>
                                            <div class="flex items-center gap-3">
                                                <div class="hidden h-1.5 w-24 overflow-hidden rounded-full bg-slate-200 sm:block">
                                                    <div class="h-full rounded-full bg-emerald-500" style="width: {{ $pct }}%"></div>
                                                </div>
                                                <span class="whitespace-nowrap text-xs text-slate-500">{{ $t['done'] }} / {{ $t['total'] }}</span>
                                            </div>
                                        </div>
                                        <ul class="divide-y divide-slate-100">
                                            @forelse ($block['items'] as $row)
                                                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm max-sm:px-3">
                                                    <div class="min-w-0">
                                                        <p class="truncate text-slate-800 max-sm:whitespace-normal">{{ $row['title'] }}</p>
                                                        <p class="text-xs text-slate-400">{{ $typeLabels[$row['item']->item_type->value] ?? $row['item']->item_type->value }}</p>
                                                    </div>
                                                    <div class="flex items-center gap-2">
                                                        @if ($row['excused'])
                                                            <x-admin.badge color="blue">Excused</x-admin.badge>
                                                            <form method="POST" action="{{ route('admin.enrollments.unexcuse', [$enrollment, $row['item']]) }}">
                                                                @csrf @method('DELETE')
                                                                <x-admin.button type="submit" size="sm" variant="ghost">Undo</x-admin.button>
                                                            </form>
                                                        @elseif ($row['done'])
                                                            <x-admin.badge color="green">{{ $viaLabels[$row['row']->completed_via] ?? 'Done' }}</x-admin.badge>
                                                            <span class="text-xs text-slate-400">{{ $row['row']->completed_at?->format('d M') }}</span>
                                                        @else
                                                            @if ($row['row']?->status === 'watching')
                                                                <x-admin.badge color="gray">Watching</x-admin.badge>
                                                            @else
                                                                <span class="text-xs text-slate-400">Not done</span>
                                                            @endif
                                                            <form method="POST" action="{{ route('admin.enrollments.excuse', [$enrollment, $row['item']]) }}"
                                                                data-confirm="Excuse this item? It stops counting against this student's progress." onsubmit="return confirm(this.dataset.confirm)">
                                                                @csrf
                                                                <x-admin.button type="submit" size="sm" variant="secondary">Excuse</x-admin.button>
                                                            </form>
                                                        @endif
                                                    </div>
                                                </li>
                                            @empty
                                                <li class="px-4 py-3 text-sm text-slate-400">No items in this module.</li>
                                            @endforelse
                                        </ul>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @empty
                        <p class="text-sm text-slate-400">This course has no curriculum yet.</p>
                    @endforelse
                </div>
            </x-admin.card>

            {{-- results --}}
            <x-admin.card title="Exams and assignments" :padded="false">
                @if ($work->isEmpty())
                    <x-admin.empty-state icon="file" title="Nothing given yet" message="Exams and published assignments of this batch show here." />
                @else
                    <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                        <x-slot:head><th>Title</th><th>Submitted</th><th>Marks</th><th>Status</th><th class="text-right"></th></x-slot:head>
                        @foreach ($work as $row)
                            @php $r = $row['result']; $w = $row['work']; @endphp
                            <tr>
                                <td>
                                    <p class="font-medium text-slate-900 max-sm:min-w-52 max-sm:whitespace-normal">{{ $w->title }}</p>
                                    <p class="text-xs text-slate-500">{{ $row['type'] === 'exam' ? 'Exam · '.$w->startsAt()->format('d M Y') : 'Assignment · due '.$w->due_at->format('d M Y') }}</p>
                                </td>
                                <td class="whitespace-nowrap">
                                    @if ($r?->submitted_at)
                                        {{ $r->submitted_at->format('d M, h:i A') }} @if ($r->is_late) <x-admin.badge color="amber">Late</x-admin.badge> @endif
                                    @else <span class="text-slate-400">—</span> @endif
                                </td>
                                <td>
                                    @if ($r?->status === 'graded') <span class="font-semibold text-slate-900">{{ $marks($r->marks_obtained) }}</span> <span class="text-slate-400">/ {{ $r->total_marks }}</span>
                                    @else <span class="text-slate-400">—</span> @endif
                                </td>
                                <td>
                                    @switch($r?->status)
                                        @case('graded') <x-admin.badge color="green">Graded</x-admin.badge> @break
                                        @case('submitted') <x-admin.badge color="amber">To mark</x-admin.badge> @break
                                        @case('absent') <x-admin.badge color="red">Absent</x-admin.badge> @break
                                        @default <x-admin.badge color="gray">Not submitted</x-admin.badge>
                                    @endswitch
                                </td>
                                <td class="text-right">
                                    <a href="{{ $row['type'] === 'exam' ? route('admin.batch-exams.answers', $w) : route('admin.batch-assignments.submissions', $w) }}?q={{ urlencode((string) $student?->phone) }}"
                                        class="text-sm font-medium text-indigo-600 hover:underline">Open</a>
                                </td>
                            </tr>
                        @endforeach
                    </x-admin.table>
                @endif
            </x-admin.card>

            {{-- attendance --}}
            <x-admin.card title="Live class attendance" :padded="false">
                @if ($classes->isEmpty())
                    <x-admin.empty-state icon="video" title="No class held yet" />
                @else
                    <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                        <x-slot:head><th>Class</th><th>Date</th><th>Joined</th><th>Status</th><th class="text-right"></th></x-slot:head>
                        @foreach ($classes as $row)
                            @php $c = $row['class']; @endphp
                            <tr>
                                <td class="font-medium text-slate-900 max-sm:min-w-60 max-sm:whitespace-normal!">{{ $c->item?->objective ?: ($c->item?->content?->name ?: 'Live class') }}</td>
                                <td class="whitespace-nowrap">{{ $c->class_start_time->format('d M Y, h:i A') }}</td>
                                <td class="whitespace-nowrap">{{ $row['mark']?->first_joined_at?->format('h:i A') ?? '—' }}</td>
                                <td><x-admin.badge :color="$statusColors[$row['status']] ?? 'gray'">{{ $row['status'] === 'ongoing' ? 'Not joined yet' : ucfirst($row['status']) }}</x-admin.badge></td>
                                <td class="text-right">
                                    <a href="{{ route('admin.batch-classes.attendance', $c) }}?q={{ urlencode((string) $student?->phone) }}" class="text-sm font-medium text-indigo-600 hover:underline">Change</a>
                                </td>
                            </tr>
                        @endforeach
                    </x-admin.table>
                @endif
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.student-card :student="$student" />

            {{-- access period --}}
            <x-admin.card title="Access period">
                <p class="text-sm text-slate-500">Videos, recordings and resources open until:</p>
                <p class="mt-1 text-lg font-semibold {{ $expires && ! $expires->isFuture() ? 'text-red-600' : 'text-slate-900' }}">
                    {{ $expires ? $expires->format('d M Y, h:i A') : 'No time limit' }}
                </p>
                @if ($expires && ! $expires->isFuture())
                    <p class="text-xs text-red-600">Access has ended.</p>
                @endif

                @if ($expires)
                    <form method="POST" action="{{ route('admin.enrollments.extend', $enrollment) }}" class="mt-5 space-y-3 border-t border-slate-100 pt-4"
                        x-data="{ by: '{{ old('until') ? 'date' : 'days' }}' }">
                        @csrf
                        <p class="text-sm font-medium text-slate-900">Extend access</p>
                        <div class="inline-flex rounded-lg bg-slate-100 p-1 text-xs font-medium">
                            <button type="button" @click="by = 'days'" :class="by === 'days' ? 'bg-white shadow-sm text-slate-900' : 'text-slate-500'" class="rounded-md px-3 py-1">By days</button>
                            <button type="button" @click="by = 'date'" :class="by === 'date' ? 'bg-white shadow-sm text-slate-900' : 'text-slate-500'" class="rounded-md px-3 py-1">To a date</button>
                        </div>
                        <div x-show="by === 'days'">
                            <x-admin.input name="days" type="number" min="1" max="3650" label="Days to add" placeholder="30" x-bind:disabled="by !== 'days'"
                                hint="Added to the current end, or to today if access has ended." />
                        </div>
                        <div x-show="by === 'date'" x-cloak>
                            <x-admin.input name="until" type="date" label="New last day" :min="now()->addDay()->toDateString()" x-bind:disabled="by !== 'date'"
                                hint="Access runs to the end of that day." />
                        </div>
                        <x-admin.input name="reason" label="Reason" placeholder="Missed classes for an illness" maxlength="255" required />
                        <x-admin.button type="submit" class="w-full">Extend access</x-admin.button>
                    </form>
                @endif
            </x-admin.card>

            @if ($enrollment->accessExtensions->isNotEmpty() || $renewals->isNotEmpty())
                <x-admin.card title="Access history">
                    <ul class="space-y-3 text-sm">
                        @foreach ($enrollment->accessExtensions as $ext)
                            <li>
                                <p class="font-medium text-slate-900">+{{ $ext->days_added }} {{ str('day')->plural($ext->days_added) }} → {{ $ext->new_expires_at->format('d M Y') }}</p>
                                <p class="text-slate-600">{{ $ext->reason }}</p>
                                <p class="text-xs text-slate-400">Extended by {{ $ext->extendedBy?->name ?? 'an admin' }}, {{ $ext->created_at->format('d M Y, h:i A') }}</p>
                            </li>
                        @endforeach
                        @foreach ($renewals as $renewal)
                            <li>
                                <p class="font-medium text-slate-900">Paid renewal → {{ $renewal->renewed_until->format('d M Y') }}</p>
                                <p class="text-xs text-slate-400">
                                    @if ($renewal->order)
                                        <a href="{{ route('admin.orders.show', $renewal->order) }}" class="text-indigo-600 hover:underline">{{ $renewal->order->order_no }}</a>
                                        · {{ $renewal->order->completed_at?->format('d M Y') }}
                                    @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </x-admin.card>
            @endif

            <x-admin.card title="Certificate">
                @if ($certificate)
                    <x-admin.info-list :items="[
                        'Number' => $certificate->certificate_no,
                        'Issued' => $certificate->issued_at->format('d M Y'),
                    ]" />
                    @if ($certificate->isRejected())
                        <p class="mt-3 text-sm text-red-700"><span class="font-medium">Rejected</span> on {{ $certificate->rejected_at->format('d M Y') }}: {{ $certificate->reject_reason }}</p>
                    @endif
                    {{-- two buttons per row; a rejected certificate only has Open --}}
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <x-admin.certificate-actions :certificate="$certificate" class="contents!" />
                        <x-admin.button :href="route('admin.certificates.show', $certificate)" variant="secondary" size="sm" :class="$certificate->isRejected() ? 'col-span-2' : ''">Open certificate</x-admin.button>
                    </div>
                @else
                    <p class="text-sm text-slate-500">Not issued yet. {{ $certificateWaiting }}</p>
                @endif
            </x-admin.card>

            <x-admin.card title="Order">
                <x-admin.info-list :items="[
                    'Order' => $enrollment->orderItem?->order?->order_no,
                    'Payment' => $enrollment->orderItem?->payment_plan?->value === 'installment' ? 'Installments' : 'Full payment',
                    'Dues paid' => $installments->where('status', \App\Enums\InstallmentStatus::Paid)->count().' of '.$installments->count(),
                ]" />
                @if ($enrollment->orderItem?->order)
                    <x-admin.button :href="route('admin.orders.show', $enrollment->orderItem->order)" variant="secondary" size="sm" class="mt-3 w-full">Open order</x-admin.button>
                @endif
            </x-admin.card>
        </div>
    </div>
</x-admin.layout>
