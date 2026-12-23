{{-- Attendance of one live class. See AttendanceController. --}}
@php
    $title = $class->item?->objective ?: ($class->item?->content?->name ?: 'Live class');
    $statusColors = ['present' => 'green', 'late' => 'amber', 'excused' => 'blue', 'absent' => 'red'];
    $initials = fn ($name) => collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('') ?: '?';
    $filterLabels = ['all' => 'All', 'present' => 'Present', 'late' => 'Late', 'excused' => 'Excused', 'absent' => 'Absent'];
@endphp
<x-admin.layout :title="'Attendance: '.$title">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-x-3 gap-y-1 sm:flex-nowrap sm:gap-3">
        <div class="contents min-w-0 sm:block">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-2 sm:gap-3">
                <h1 class="text-2xl font-semibold text-slate-900">{{ $title }}</h1>
                <x-admin.state-badge :status="$class->status" />
            </div>
            <p class="order-last mt-1 basis-full text-sm text-slate-500">
                {{ $class->batch?->name }} · {{ $class->item?->module?->title }} · {{ $class->class_start_time->format('d M Y, h:i A') }} – {{ $class->endsAt()->format('h:i A') }}
                @if ($class->instructor) · {{ $class->instructor->name }} @endif
            </p>
        </div>
        <x-admin.button :href="route('admin.batches.show', $class->batch).'#classes'" variant="secondary" class="shrink-0">
            <x-admin.icon name="arrow-left" class="size-4" /> Back
        </x-admin.button>
    </div>

    @if (! $started)
        <x-admin.alert type="info" class="mb-6">The class hasn't started yet. You can already mark a student as excused; present, late and absent come once it starts.</x-admin.alert>
    @elseif (! $ended)
        <x-admin.alert type="info" class="mb-6">The class is on now. Students who join through the website are recorded automatically.</x-admin.alert>
    @endif

    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4 max-sm:[&>div]:gap-3 max-sm:[&>div]:p-3 max-sm:[&>div>span]:size-9 max-sm:[&_p]:whitespace-normal">
        <x-admin.stat-card label="Present" :value="$counts['present']" icon="check-circle" :hint="'of '.$total.' '.str('student')->plural($total)" />
        <x-admin.stat-card label="Late" :value="$counts['late']" icon="clock" hint="joined 10+ minutes after the start" />
        <x-admin.stat-card label="Excused" :value="$counts['excused']" icon="shield" />
        <x-admin.stat-card label="Absent" :value="$counts['absent'] + ($ended ? $noRecord : 0)" icon="x-circle"
            :hint="$ended ? 'never joined, or marked absent' : ($noRecord ? $noRecord.' not joined yet' : null)" />
    </div>

    <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav class="flex flex-wrap gap-2" aria-label="Filter">
            @foreach ($filterLabels as $key => $label)
                <a href="{{ request()->fullUrlWithQuery(['filter' => $key === 'all' ? null : $key, 'page' => null]) }}"
                    @class(['rounded-full px-3 py-1.5 text-sm font-medium ring-1 ring-inset transition',
                        'bg-indigo-600 text-white ring-indigo-600' => $filter === $key,
                        'bg-white text-slate-600 ring-slate-300 hover:bg-slate-50' => $filter !== $key])>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" class="flex gap-2">
            @if ($filter !== 'all') <input type="hidden" name="filter" value="{{ $filter }}"> @endif
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search student name, email or phone..."
                class="block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600 lg:w-72">
            <x-admin.button type="submit" variant="secondary">Search</x-admin.button>
        </form>
    </div>

    <x-admin.card :padded="false">
        @if ($students->isEmpty())
            <x-admin.empty-state icon="users" title="No students here" :message="$total ? 'Nobody matches this filter.' : 'No student is enrolled in this batch yet.'" />
        @else
            <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                <x-slot:head>
                    <th>Student</th>
                    <th>Joined</th>
                    <th>Recorded by</th>
                    <th>Status</th>
                    <th class="text-right">Set to</th>
                </x-slot:head>
                @foreach ($students as $enrollment)
                    @php
                        $mark = $enrollment->attendance->first();
                        $student = $enrollment->student;
                        $status = $mark?->status ?? ($ended ? 'absent' : null);
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('admin.enrollments.show', $enrollment) }}" class="group flex items-center gap-3">
                                @if ($student?->avatarUrl())
                                    <img src="{{ $student->avatarUrl() }}" alt="" class="size-9 rounded-full object-cover">
                                @else
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-xs font-semibold text-indigo-600">{{ $initials($student?->name) }}</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-slate-900 group-hover:text-indigo-600">{{ $student?->name ?? 'Student removed' }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ $student?->phone ?? $student?->email }}</span>
                                </span>
                            </a>
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($mark?->first_joined_at)
                                {{ $mark->first_joined_at->format('h:i A') }}
                                @if ($mark->join_count > 1) <span class="text-xs text-slate-400">· joined {{ $mark->join_count }} times</span> @endif
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="text-slate-500">
                            @if ($mark?->markedBy) {{ $mark->markedBy->name }}
                            @elseif ($mark) Join link
                            @else <span class="text-slate-400">—</span> @endif
                        </td>
                        <td>
                            @if ($status)
                                <x-admin.badge :color="$statusColors[$status]">{{ ucfirst($status) }}</x-admin.badge>
                            @else
                                <span class="text-slate-400">Not yet</span>
                            @endif
                        </td>
                        <td class="text-right">
                            @if ($class->status->value !== 'cancelled')
                                <form method="POST" action="{{ route('admin.batch-classes.attendance.mark', [$class, $enrollment]) }}" class="inline-flex justify-end gap-1">
                                    @csrf @method('PUT')
                                    @foreach (['present', 'late', 'excused', 'absent'] as $option)
                                        @if ($started || $option === 'excused')
                                            <button type="submit" name="status" value="{{ $option }}" @disabled($mark?->status === $option)
                                                @class(['rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset transition disabled:cursor-default',
                                                    'bg-slate-900 text-white ring-slate-900' => $mark?->status === $option,
                                                    'bg-white text-slate-600 ring-slate-300 hover:bg-slate-50' => $mark?->status !== $option])>{{ ucfirst($option) }}</button>
                                        @endif
                                    @endforeach
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    @if ($students->hasPages())
        <div class="mt-4">{{ $students->links() }}</div>
    @endif
</x-admin.layout>
