{{-- Certificates of completion. See Admin\Batch\CertificateController. --}}
@php $filtered = request()->filled('q') || $courseId || $status; @endphp
<x-admin.layout title="Certificates">
    <x-admin.page-header title="Certificates"
        description="Issued on their own once a student completes a course and has paid all of it." />

    <form method="GET" action="{{ route('admin.certificates.index') }}" class="mb-6 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-2 sm:grid-cols-2 sm:gap-3 lg:grid-cols-[1fr_16rem_10rem_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by number, name, email or phone..."
               class="col-span-3 block w-full sm:col-span-1 rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600">

        <select name="course" class="block w-full rounded-lg border-0 bg-white px-2 py-2 sm:px-3 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600">
            <option value="">All courses</option>
            @foreach ($courses as $course)
                <option value="{{ $course->id }}" @selected($courseId === $course->id)>{{ $course->title }}</option>
            @endforeach
        </select>

        <select name="status" class="block w-full rounded-lg border-0 bg-white px-2 py-2 sm:px-3 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600">
            <option value="">All</option>
            <option value="valid" @selected($status === 'valid')>Valid</option>
            <option value="rejected" @selected($status === 'rejected')>Rejected</option>
        </select>

        <div class="flex gap-2">
            <x-admin.button type="submit">Filter</x-admin.button>
            @if ($filtered)
                <x-admin.button :href="route('admin.certificates.index')" variant="secondary">Reset</x-admin.button>
            @endif
        </div>
    </form>

    <x-admin.card :padded="false">
        @if ($certificates->isEmpty())
            <x-admin.empty-state icon="award"
                :title="$filtered ? 'No certificate matches your filter' : 'No certificates yet'"
                message="A certificate appears here the moment a student completes a course that is fully paid." />
        @else
            <x-admin.table class="max-sm:[&_td:not(:last-child)]:whitespace-nowrap">
                <x-slot:head>
                    <th>Certificate</th>
                    <th>Name</th>
                    <th>Course</th>
                    <th>Completed</th>
                    <th>Sent</th>
                    <th class="text-right">Actions</th>
                </x-slot:head>
                @foreach ($certificates as $certificate)
                    <tr class="cursor-pointer hover:bg-slate-50" onclick="if (!event.target.closest('a,button,form,[role=dialog]')) window.location='{{ route('admin.certificates.show', $certificate) }}'">
                        <td class="whitespace-nowrap">
                            <a href="{{ route('admin.certificates.show', $certificate) }}" class="font-mono text-xs font-medium text-indigo-600 hover:text-indigo-500">{{ $certificate->certificate_no }}</a>
                            <p class="text-xs text-slate-500">{{ $certificate->issued_at->format('d M Y') }}</p>
                            @if ($certificate->isRejected())
                                <x-admin.badge color="red" class="mt-1">Rejected</x-admin.badge>
                            @endif
                        </td>
                        <td>
                            <p class="font-medium text-slate-900">{{ $certificate->data['name'] }}</p>
                            <p class="text-xs text-slate-500">{{ $certificate->student?->email }}</p>
                        </td>
                        <td>
                            <p class="text-slate-900">{{ $certificate->course?->title ?? $certificate->data['course'] }}</p>
                            <p class="text-xs text-slate-500">Batch {{ $certificate->data['batch'] }}</p>
                        </td>
                        <td class="whitespace-nowrap text-slate-500">{{ \Illuminate\Support\Carbon::parse($certificate->data['completed_on'])->format('d M Y') }}</td>
                        <td class="whitespace-nowrap text-xs">
                            <span class="{{ $certificate->emailed_at ? 'text-emerald-600' : 'text-slate-400' }}" title="{{ $certificate->emailed_at ? 'Emailed '.$certificate->emailed_at->format('d M Y, h:i A') : 'Not emailed yet' }}">Email {{ $certificate->emailed_at ? '✓' : '–' }}</span>
                            <span class="ml-2 {{ $certificate->sms_sent_at ? 'text-emerald-600' : 'text-slate-400' }}" title="{{ $certificate->sms_sent_at ? 'Texted '.$certificate->sms_sent_at->format('d M Y, h:i A') : 'Not texted yet' }}">SMS {{ $certificate->sms_sent_at ? '✓' : '–' }}</span>
                        </td>
                        <td class="text-right">
                            <x-admin.certificate-actions :certificate="$certificate" compact class="justify-end" />
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    @if ($certificates->hasPages())
        <div class="mt-4">{{ $certificates->links() }}</div>
    @endif
</x-admin.layout>
