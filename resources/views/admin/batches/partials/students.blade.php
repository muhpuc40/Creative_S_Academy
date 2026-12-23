{{-- Students enrolled in the batch. Counts come with the page query (BatchController::students). --}}
@php
    $initials = fn ($name) => collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('') ?: '?';
@endphp

<div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <p class="text-sm text-slate-500">
        Attendance counts the {{ $studentTotals['liveClasses'] }} live {{ str('class')->plural($studentTotals['liveClasses']) }} that are over. Open a student for their progress, marks and access.
    </p>
    <form method="GET" action="{{ route('admin.batches.show', $batch) }}#students" class="flex gap-2">
        <input type="search" name="student" value="{{ request('student') }}" placeholder="Search name, email or phone..."
            class="block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600 sm:w-64">
        <x-admin.button type="submit" variant="secondary">Search</x-admin.button>
        @if (request()->filled('student'))
            <x-admin.button :href="route('admin.batches.show', $batch).'#students'" variant="ghost">Reset</x-admin.button>
        @endif
    </form>
</div>

<x-admin.card :padded="false">
    @if ($students->isEmpty())
        <x-admin.empty-state icon="users" :title="request()->filled('student') ? 'No student matches' : 'No students yet'"
            :message="request()->filled('student') ? null : 'Students show up here once their first payment is verified.'" />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
            <x-slot:head>
                <th>Student</th>
                <th>Progress</th>
                <th>Attendance</th>
                <th>Assignments</th>
                <th>Exams</th>
                <th>Access until</th>
                <th>Last active</th>
            </x-slot:head>
            @foreach ($students as $enrollment)
                @php
                    $student = $enrollment->student;
                    $heldForThem = $studentTotals['liveClasses'] - $enrollment->excused_count;
                    $attendance = $heldForThem > 0 ? round($enrollment->attended_count / $heldForThem * 100) : null;
                    $expires = $enrollment->access_expires_at;
                    $progress = (float) $enrollment->progress_percent;
                @endphp
                <tr class="cursor-pointer hover:bg-slate-50" onclick="if (! event.target.closest('a')) location.href = this.dataset.href"
                    data-href="{{ route('admin.enrollments.show', $enrollment) }}">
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
                    <td class="min-w-32">
                        <div class="flex items-center gap-2">
                            <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full {{ $enrollment->completed_at ? 'bg-emerald-500' : 'bg-indigo-500' }}" style="width: {{ min(100, $progress) }}%"></div>
                            </div>
                            <span class="text-xs font-medium text-slate-700">{{ rtrim(rtrim(number_format($progress, 1), '0'), '.') }}%</span>
                        </div>
                    </td>
                    <td>
                        @if ($attendance === null)
                            <span class="text-slate-400">—</span>
                        @else
                            <span @class(['font-medium', 'text-emerald-700' => $attendance >= 75, 'text-amber-700' => $attendance >= 50 && $attendance < 75, 'text-red-600' => $attendance < 50])>{{ $attendance }}%</span>
                            <span class="text-xs text-slate-400">({{ $enrollment->attended_count }}/{{ $heldForThem }})</span>
                        @endif
                    </td>
                    <td>{{ $enrollment->assignments_count }} <span class="text-slate-400">/ {{ $studentTotals['assignments'] }}</span></td>
                    <td>{{ $enrollment->exams_count }} <span class="text-slate-400">/ {{ $studentTotals['exams'] }}</span></td>
                    <td class="whitespace-nowrap">
                        @if (! $expires)
                            <span class="text-slate-400">No limit</span>
                        @elseif (! $expires->isFuture())
                            <x-admin.badge color="red">Ended {{ $expires->format('d M Y') }}</x-admin.badge>
                        @elseif ($expires->lt(now()->addDays(15)))
                            <x-admin.badge color="amber">{{ $expires->format('d M Y') }}</x-admin.badge>
                        @else
                            {{ $expires->format('d M Y') }}
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-slate-500">{{ $enrollment->last_activity_at?->diffForHumans() ?? 'Never' }}</td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>

@if ($students->hasPages())
    <div class="mt-4">{{ $students->links() }}</div>
@endif
