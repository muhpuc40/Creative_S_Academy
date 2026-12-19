@php
    $profile = $instructor->profile ?? new \App\Models\InstructorProfile();
    $state = $instructor->status === \App\Enums\UserStatus::Suspended ? 'suspended' : $instructor->approval_status->value;
    $color = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'suspended' => 'gray'][$state];
    $link = fn (?string $url) => $url
        ? new \Illuminate\Support\HtmlString('<a href="'.e($url).'" target="_blank" rel="noopener noreferrer" class="break-all text-indigo-600 hover:underline">'.e(preg_replace('#^https?://(www\.)?#', '', $url)).'</a>')
        : null;
@endphp
<x-admin.layout :title="$instructor->name">
    <x-admin.page-header :title="$instructor->name" :description="$instructor->email . ($instructor->phone ? ' · ' . $instructor->phone : '')">
        <x-admin.button :href="route('admin.instructors.index')" variant="secondary">
            <x-admin.icon name="arrow-left" class="size-4" /> Back
        </x-admin.button>
        @if ($instructor->approval_status === \App\Enums\ApprovalStatus::Pending)
            <form method="POST" action="{{ route('admin.instructors.reject', $instructor) }}" onsubmit="return confirm('Reject this instructor?')">
                @csrf @method('PATCH')
                <x-admin.button type="submit" variant="secondary">Reject</x-admin.button>
            </form>
            <form method="POST" action="{{ route('admin.instructors.approve', $instructor) }}" onsubmit="return confirm('Approve this instructor?')">
                @csrf @method('PATCH')
                <x-admin.button type="submit"><x-admin.icon name="check" class="size-4" /> Approve</x-admin.button>
            </form>
        @endif
    </x-admin.page-header>

    <div class="mb-6 flex flex-wrap items-center gap-2">
        <x-admin.badge :color="$color">{{ ucfirst($state) }}</x-admin.badge>
        @if ($instructor->isProfileComplete())
            <x-admin.badge color="green">Profile complete</x-admin.badge>
        @else
            <x-admin.badge color="amber">Incomplete profile</x-admin.badge>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="space-y-6">
            @include('admin.people.partials.profile-personal', ['user' => $instructor, 'details' => $profile])

            <x-admin.card title="Professional">
                <x-admin.info-list :items="[
                    'Profession / position' => $instructor->designation,
                    'Company / organization' => $profile->company,
                    'Experience' => $profile->experience_years === null ? null : $profile->experience_years . ' ' . \Illuminate\Support\Str::plural('year', $profile->experience_years),
                    'Social profile' => $link($profile->social_url),
                    'Portfolio' => $link($profile->portfolio_url),
                    'Teaching demo' => $link($profile->demo_url),
                ]" />

                @foreach (['Professional skills' => $profile->skills, 'Can teach' => $profile->teach_subjects, 'Bio' => $instructor->bio] as $label => $text)
                    <h3 class="mt-5 text-sm font-semibold text-slate-900">{{ $label }}</h3>
                    <p class="mt-1 whitespace-pre-line text-sm leading-6 {{ $text ? 'text-slate-700' : 'text-slate-500' }}">{{ $text ?: 'Not filled in yet.' }}</p>
                @endforeach
            </x-admin.card>
        </div>

        <div class="space-y-6">
            @include('admin.people.partials.profile-payment-identity', ['details' => $profile, 'documentUrl' => route('admin.instructors.document', $instructor)])
        </div>
    </div>
</x-admin.layout>
