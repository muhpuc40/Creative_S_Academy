{{-- One certificate. See Admin\Batch\CertificateController. --}}
@php
    $student = $certificate->student;
    $renamed = $student && $student->name !== $d['name'];
    $rejected = $certificate->isRejected();
@endphp
<x-admin.layout :title="$certificate->certificate_no">
    @push('styles')
        @include('certificates._fonts')
        @include('certificates._styles')
    @endpush

    <div class="mb-6 flex flex-wrap items-start justify-between gap-x-3 gap-y-1 sm:flex-nowrap sm:gap-3">
        <div class="contents min-w-0 sm:block">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-2 sm:gap-3">
                <h1 class="font-mono text-2xl font-semibold text-slate-900">{{ $certificate->certificate_no }}</h1>
                @if ($rejected)
                    <x-admin.badge color="red">Rejected</x-admin.badge>
                @else
                    <x-admin.badge color="green">Issued {{ $certificate->issued_at->format('d M Y') }}</x-admin.badge>
                @endif
            </div>
            <p class="order-last mt-1 basis-full text-sm text-slate-500">{{ $d['name'] }} · {{ $d['course'] }} · Batch {{ $d['batch'] }}</p>
        </div>
        <x-admin.back-button :fallback="route('admin.certificates.index')" class="shrink-0" />
    </div>

    @if ($rejected)
        <div class="mb-6 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-inset ring-red-600/20">
            <p>
                <span class="font-medium">Rejected</span> on {{ $certificate->rejected_at->format('d M Y, h:i A') }}
                by {{ $certificate->rejectedBy?->name ?? 'a removed admin' }}. Its page and PDF don't open.
            </p>
            <p class="mt-1 whitespace-pre-line"><span class="font-medium">Reason:</span> {{ $certificate->reject_reason }}</p>
        </div>
    @endif

    @if ($errors->any())
        <x-admin.alert type="error" class="mb-6">{{ $errors->first() }}</x-admin.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.card title="Certificate" class="max-sm:[&>header]:flex-wrap max-sm:[&>header>div]:w-full">
                <x-slot:actions>
                    <x-admin.certificate-actions :certificate="$certificate" reject :class="$rejected ? '' : 'max-sm:grid max-sm:w-full max-sm:grid-cols-2'" />
                </x-slot:actions>
                {{-- the real certificate, scaled to the card's width --}}
                <div x-data="{ scale: 1 }" x-init="
                        const fit = () => { scale = $el.clientWidth / $refs.sheet.offsetWidth };
                        fit(); new ResizeObserver(fit).observe($el);
                        document.fonts?.ready.then(fit);
                    " class="relative w-full overflow-hidden rounded-lg"
                    :style="`height: ${$refs.sheet?.offsetHeight * scale}px`">
                    <div x-ref="sheet" class="absolute left-0 top-0 origin-top-left" :style="`transform: scale(${scale})`">
                        @include('certificates._document')
                    </div>
                </div>
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.student-card :student="$student" />

            <x-admin.card title="Details">
                <x-admin.info-list :items="[
                    'Name on certificate' => $d['name'],
                    'Course' => $d['course'],
                    'Batch' => $d['batch'],
                    'Completed on' => $completedOn,
                    'Issued on' => $certificate->issued_at->format('d M Y, h:i A'),
                    'Emailed' => $certificate->emailed_at?->format('d M Y, h:i A') ?? 'Not yet',
                    'SMS sent' => $certificate->sms_sent_at?->format('d M Y, h:i A') ?? 'Not yet',
                ]" />
                <x-admin.button :href="route('admin.enrollments.show', $certificate->enrollment_id)" variant="secondary" size="sm" class="mt-3 w-full">
                    Open enrollment
                </x-admin.button>
            </x-admin.card>

            <x-admin.card title="Correct the name">
                <form method="POST" action="{{ route('admin.certificates.rename', $certificate->id) }}" class="space-y-3">
                    @csrf
                    @method('PATCH')
                    <x-admin.input name="name" label="Name on certificate" :value="$d['name']" maxlength="80" required
                        hint="The number and link stay the same." />
                    @if ($renamed)
                        <p class="text-xs text-amber-600">The student's profile name is now "{{ $student->name }}".</p>
                    @endif
                    <x-admin.button type="submit" class="w-full">Save name</x-admin.button>
                </form>
            </x-admin.card>
        </div>
    </div>
</x-admin.layout>
