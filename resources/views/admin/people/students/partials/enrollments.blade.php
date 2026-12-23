<x-admin.card :padded="false">
    @if ($student->enrollments->isEmpty())
        <x-admin.empty-state icon="book" title="No enrollments" message="Courses appear here once a payment opens them." />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
            <x-slot:head>
                <th>Course</th>
                <th>Batch</th>
                <th>Progress</th>
                <th>Enrolled</th>
                <th>Access until</th>
                <th>Certificate</th>
            </x-slot:head>
            @foreach ($student->enrollments as $enrollment)
                <tr class="cursor-pointer hover:bg-slate-50" onclick="window.location='{{ route('admin.enrollments.show', $enrollment) }}'">
                    <td><a href="{{ route('admin.enrollments.show', $enrollment) }}" class="font-medium text-indigo-600 hover:text-indigo-500">{{ $enrollment->course?->title ?? 'Course deleted' }}</a></td>
                    <td class="text-slate-600">{{ $enrollment->batch?->name ?? '—' }}</td>
                    @php $progress = (float) $enrollment->progress_percent; @endphp
                    <td class="min-w-32">
                        <div class="flex items-center gap-2">
                            <div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full {{ $enrollment->completed_at ? 'bg-emerald-500' : 'bg-indigo-500' }}" style="width: {{ min(100, $progress) }}%"></div>
                            </div>
                            <span class="text-xs font-medium text-slate-700">{{ rtrim(rtrim(number_format($progress, 1), '0'), '.') }}%</span>
                        </div>
                    </td>
                    <td class="whitespace-nowrap text-slate-500">{{ $enrollment->enrolled_at?->format('d M Y') ?? '—' }}</td>
                    <td class="whitespace-nowrap text-slate-500">{{ $enrollment->access_expires_at?->format('d M Y') ?? 'No end' }}</td>
                    <td class="whitespace-nowrap">
                        @if ($enrollment->certificate)
                            <a href="{{ route('admin.certificates.show', $enrollment->certificate) }}" class="font-mono text-xs font-medium text-indigo-600 hover:text-indigo-500">{{ $enrollment->certificate->certificate_no }}</a>
                            @if ($enrollment->certificate->isRejected())
                                <span class="ml-1 text-xs text-red-600">Rejected</span>
                            @endif
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>
