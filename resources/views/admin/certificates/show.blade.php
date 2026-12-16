{{-- One certificate. See Admin\Batch\CertificateController. --}}
@php
    $student = $certificate->student;
    $renamed = $student && $student->name !== $d['name'];
@endphp
<x-admin.layout :title="$certificate->certificate_no">
    @push('styles')
        @include('certificates._fonts')
        @include('certificates._styles')
    @endpush

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-mono text-2xl font-semibold text-slate-900">{{ $certificate->certificate_no }}</h1>
                <x-admin.badge color="green">Issued {{ $certificate->issued_at->format('d M Y') }}</x-admin.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">{{ $d['name'] }} · {{ $d['course'] }} · Batch {{ $d['batch'] }}</p>
        </div>
        <x-admin.back-button :fallback="route('admin.certificates.index')" class="shrink-0" />
    </div>

    @if ($errors->any())
        <x-admin.alert type="error" class="mb-6">{{ $errors->first() }}</x-admin.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.card title="Certificate">
                <x-slot:actions>
                    <x-admin.certificate-actions :certificate="$certificate" />
                </x-slot:actions>
                {{-- the real certificate, scaled to the card's width --}}
                <div x-data="{ scale: 1 }" x-init="
                        const fit = () => { scale = $el.clientWidth / $refs.sheet.offsetWidth };
                        fit(); new ResizeObserver(fit).observe($el);
                        document.fonts?.ready.then(fit);
                    " class="relative w-full overflow-hidden rounded-lg ring-1 ring-slate-200"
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
