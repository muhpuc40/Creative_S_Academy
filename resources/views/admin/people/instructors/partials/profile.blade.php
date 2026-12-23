{{--
Profile tab: the Complete profile details ($profile may be an empty row); each card has an edit dialog.
Personal across the full width (photo left, details in two columns), then Identity | Payment receiving,
then Professional across the full width (title and bio are the instructor's Settings fields).
--}}
@php
    $documentUrl = route('admin.instructors.document', $instructor);
    $link = fn(?string $url) => $url
        ? new \Illuminate\Support\HtmlString('<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer" class="break-all text-indigo-600 hover:underline">' . e(preg_replace('#^https?://(www\.)?#', '', $url)) . '</a>')
        : null;
@endphp
<div class="space-y-6">
    @include('admin.people.partials.profile-personal', ['user' => $instructor, 'details' => $profile, 'editable' => true, 'wide' => true])

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        @include('admin.people.partials.profile-payment-identity', ['details' => $profile, 'documentUrl' => $documentUrl, 'editable' => true, 'cards' => ['identity']])
        @include('admin.people.partials.profile-payment-identity', ['details' => $profile, 'editable' => true, 'cards' => ['payment']])
    </div>

    <x-admin.card title="Professional">
        <x-slot:actions>@include('admin.people.partials.edit-button', ['section' => 'professional', 'label' => 'professional details'])</x-slot:actions>
        <div class="grid grid-cols-1 gap-x-10 md:grid-cols-2">
            <x-admin.info-list :items="[
        'Title' => $instructor->designation,
        'Company' => $profile->company,
        'Experience' => $profile->experience_years === null ? null : $profile->experience_years . ' ' . \Illuminate\Support\Str::plural('year', $profile->experience_years),
    ]" />
            <x-admin.info-list :items="[
        'Social profile' => $link($profile->social_url),
        'Portfolio' => $link($profile->portfolio_url),
        'Teaching demo' => $link($profile->demo_url),
    ]" />
        </div>

        @foreach (['Professional skills' => $profile->skills, 'Can teach' => $profile->teach_subjects, 'Bio' => $instructor->bio] as $label => $text)
            <h3 class="mt-5 text-sm font-semibold text-slate-900">{{ $label }}</h3>
            {{-- nl2br, not whitespace-pre-line: the text's own line breaks show, the template's spacing never does --}}
            <p class="mt-1 text-sm leading-6 {{ $text ? 'text-slate-700' : 'text-slate-500' }}">
                {!! nl2br(e($text ?: 'Not filled in yet.')) !!}
            </p>
        @endforeach
    </x-admin.card>
</div>

@include('admin.people.instructors.partials.edit-dialogs')