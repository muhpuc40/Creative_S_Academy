{{-- Assignment submissions / exam answers of one batch, with marking. See SubmissionController. --}}
@php
    $tab = $isExam ? 'exams' : 'assignments';
    $labels = [
        'all' => 'All',
        'to_mark' => 'To mark',
        'graded' => 'Graded',
        'absent' => 'Absent',
        'missing' => $isExam ? 'No answer' : 'Not submitted',
    ];
    $marks = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    $initials = fn ($name) => collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('') ?: '?';
@endphp
<x-admin.layout :title="$work->title">
    <div x-data="{ open: false, action: '', form: {} }">
        <div class="mb-6 flex flex-wrap items-start justify-between gap-x-3 gap-y-1 sm:flex-nowrap sm:gap-3">
            <div class="contents min-w-0 sm:block">
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-2 sm:gap-3">
                    <h1 class="text-2xl font-semibold text-slate-900">{{ $work->title }}</h1>
                    <x-admin.badge color="indigo">{{ $isExam ? 'Exam' : 'Assignment' }}</x-admin.badge>
                    <x-admin.state-badge :status="$work->status" />
                    @if ($isExam)
                        <x-admin.badge :color="$work->isResultPublished() ? 'green' : 'gray'">{{ $work->isResultPublished() ? 'Result published' : 'Result hidden' }}</x-admin.badge>
                    @endif
                </div>
                <p class="order-last mt-1 basis-full text-sm text-slate-500">
                    {{ $work->batch?->name }} · {{ $work->item?->module?->title }} ·
                    @if ($isExam)
                        {{ $work->startsAt()->format('d M Y, h:i A') }} – {{ $work->endsAt()->format('h:i A') }}
                    @else
                        Due {{ $work->due_at->format('d M Y, h:i A') }}{{ $work->allow_late ? ' (late allowed)' : '' }}
                    @endif
                    · Out of {{ $work->total_marks }} marks
                </p>
            </div>
            <x-admin.button :href="route('admin.batches.show', $work->batch).'#'.$tab" variant="secondary" class="shrink-0">
                <x-admin.icon name="arrow-left" class="size-4" /> Back
            </x-admin.button>
        </div>

        @if ($errors->any())
            <x-admin.alert type="error" class="mb-6">{{ $errors->first() }}</x-admin.alert>
        @endif

        {{-- at a glance --}}
        <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4 max-sm:[&>div]:gap-3 max-sm:[&>div]:p-3 max-sm:[&>div>span]:size-9 max-sm:[&_p]:whitespace-normal">
            <x-admin.stat-card label="Students" :value="$counts['students']" icon="users" />
            <x-admin.stat-card :label="$isExam ? 'Answers' : 'Submitted'" :value="$counts['to_mark'] + $counts['graded']" icon="inbox"
                :hint="! $isExam && $counts['late'] ? $counts['late'].' late' : null" />
            <x-admin.stat-card label="To mark" :value="$counts['to_mark']" icon="edit" />
            <x-admin.stat-card :label="$isExam ? 'No answer / absent' : 'Not submitted'" :value="$counts['missing'] + $counts['absent']" icon="alert-circle"
                :hint="$isExam && $counts['absent'] ? $counts['absent'].' marked absent' : null" />
        </div>

        {{-- exam result + bulk absent --}}
        @if ($isExam)
            <div class="mb-6 flex flex-col gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-900/5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-slate-600">
                    @if (! $closed)
                        The exam is still taking answers (until {{ app(\App\Services\Enrollment\SubmissionService::class)->examClosesAt($work)->format('d M Y, h:i A') }}). Absent can be marked after that.
                    @elseif ($work->isResultPublished())
                        Students can see their marks.
                    @else
                        Students see their marks once you publish the result.
                    @endif
                </p>
                <div class="flex flex-wrap gap-2">
                    @if ($closed && $counts['missing'] > 0)
                        <form method="POST" action="{{ route('admin.batch-exams.absent-all', $work) }}"
                            data-confirm="Mark the {{ $counts['missing'] }} {{ str('student')->plural($counts['missing']) }} with no answer as absent?" onsubmit="return confirm(this.dataset.confirm)">
                            @csrf
                            <x-admin.button type="submit" variant="secondary" size="sm">Mark {{ $counts['missing'] }} without an answer absent</x-admin.button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.batch-exams.result', $work) }}"
                        @if (! $work->isResultPublished() && $counts['to_mark'] > 0)
                            data-confirm="{{ $counts['to_mark'] }} {{ str('answer')->plural($counts['to_mark']) }} still {{ $counts['to_mark'] === 1 ? 'has' : 'have' }} no marks. Publish the result anyway?" onsubmit="return confirm(this.dataset.confirm)"
                        @endif>
                        @csrf @method('PATCH')
                        <x-admin.button type="submit" size="sm" :variant="$work->isResultPublished() ? 'secondary' : 'primary'">
                            {{ $work->isResultPublished() ? 'Hide result' : 'Publish result' }}
                        </x-admin.button>
                    </form>
                </div>
            </div>
        @endif

        {{-- filter + search --}}
        <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <nav class="flex flex-wrap gap-2" aria-label="Filter">
                @foreach ($filters as $key)
                    @php $n = match ($key) { 'all' => $counts['students'], 'to_mark' => $counts['to_mark'], 'graded' => $counts['graded'], 'absent' => $counts['absent'], default => $counts['missing'] }; @endphp
                    <a href="{{ request()->fullUrlWithQuery(['filter' => $key === 'all' ? null : $key, 'page' => null]) }}"
                        @class(['inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-medium ring-1 ring-inset transition',
                            'bg-indigo-600 text-white ring-indigo-600' => $filter === $key,
                            'bg-white text-slate-600 ring-slate-300 hover:bg-slate-50' => $filter !== $key])>
                        {{ $labels[$key] }} <span @class(['rounded-full px-1.5 text-xs', 'bg-white/20' => $filter === $key, 'bg-slate-100' => $filter !== $key])>{{ $n }}</span>
                    </a>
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
                <x-admin.empty-state icon="users" title="No students here" :message="$counts['students'] ? 'Nobody matches this filter.' : 'No student is enrolled in this batch yet.'" />
            @else
                <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                    <x-slot:head>
                        <th>Student</th>
                        <th>Submitted</th>
                        <th>File</th>
                        <th>Marks</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </x-slot:head>
                    @foreach ($students as $enrollment)
                        @php $result = $enrollment->results->first(); $student = $enrollment->student; @endphp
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
                                @if ($result?->submitted_at)
                                    {{ $result->submitted_at->format('d M Y, h:i A') }}
                                    @if ($result->is_late) <x-admin.badge color="amber">Late</x-admin.badge> @endif
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td>
                                @if ($result?->file_path)
                                    <a href="{{ route('admin.results.file', $result) }}" target="_blank" rel="noopener" class="inline-flex max-w-48 items-center gap-1 text-indigo-600 hover:underline" title="{{ $result->file_name }}">
                                        <x-admin.icon name="file" class="size-4 shrink-0" /> <span class="truncate">{{ $result->file_name ?: 'Open' }}</span>
                                    </a>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td>
                                @if ($result?->status === 'graded')
                                    <p class="font-semibold text-slate-900">{{ $marks($result->marks_obtained) }} <span class="font-normal text-slate-400">/ {{ $result->total_marks }}</span></p>
                                    @if ($result->feedback) <p class="max-w-56 truncate text-xs text-slate-500" title="{{ $result->feedback }}">{{ $result->feedback }}</p> @endif
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td>
                                @switch($result?->status)
                                    @case('graded') <x-admin.badge color="green">Graded</x-admin.badge> @break
                                    @case('submitted') <x-admin.badge color="amber">To mark</x-admin.badge> @break
                                    @case('absent') <x-admin.badge color="red">Absent</x-admin.badge> @break
                                    @default <x-admin.badge color="gray">{{ $closed ? ($isExam ? 'No answer' : 'Missed') : 'Not yet' }}</x-admin.badge>
                                @endswitch
                                @if ($result?->gradedBy && $result->graded_at)
                                    <p class="mt-1 text-xs text-slate-400">by {{ $result->gradedBy->name }}, {{ $result->graded_at->format('d M') }}</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-right">
                                @if ($result?->submitted_at)
                                    <x-admin.button type="button" size="sm" :variant="$result->status === 'graded' ? 'secondary' : 'primary'"
                                        @click="form = {{ \Illuminate\Support\Js::from(['student' => $student?->name ?? 'Student', 'marks' => $result->marks_obtained !== null ? $marks($result->marks_obtained) : '', 'feedback' => $result->feedback ?? '']) }}; action = '{{ route('admin.results.grade', $result) }}'; open = true">
                                        {{ $result->status === 'graded' ? 'Edit marks' : 'Grade' }}
                                    </x-admin.button>
                                @elseif ($result?->status === 'absent')
                                    <form method="POST" action="{{ route('admin.results.absent.destroy', $result) }}" class="inline">
                                        @csrf @method('DELETE')
                                        <x-admin.button type="submit" size="sm" variant="ghost">Undo absent</x-admin.button>
                                    </form>
                                @elseif ($isExam && $closed)
                                    <form method="POST" action="{{ route('admin.batch-exams.absent', [$work, $enrollment]) }}" class="inline">
                                        @csrf
                                        <x-admin.button type="submit" size="sm" variant="secondary">Mark absent</x-admin.button>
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

        {{-- grade dialog (one for every row) --}}
        <x-admin.dialog show="open" close="open = false" title="'Marks: ' + (form.student || '')">
            <form method="POST" :action="action" class="space-y-4">
                @csrf @method('PATCH')
                <div>
                    <label for="grade_marks" class="mb-1.5 block text-sm font-medium text-slate-700">Marks (out of {{ $work->total_marks }})</label>
                    <input id="grade_marks" name="marks" type="number" step="0.01" min="0" max="{{ $work->total_marks }}" x-model="form.marks" required
                        class="block w-full rounded-lg border-0 px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600">
                </div>
                <div>
                    <label for="grade_feedback" class="mb-1.5 block text-sm font-medium text-slate-700">Feedback <span class="font-normal text-slate-400">(optional, the student sees it)</span></label>
                    <textarea id="grade_feedback" name="feedback" rows="4" maxlength="2000" x-model="form.feedback"
                        class="block w-full rounded-lg border-0 px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <x-admin.button type="button" variant="secondary" @click="open = false">Cancel</x-admin.button>
                    <x-admin.button type="submit">Save marks</x-admin.button>
                </div>
            </form>
        </x-admin.dialog>
    </div>
</x-admin.layout>
