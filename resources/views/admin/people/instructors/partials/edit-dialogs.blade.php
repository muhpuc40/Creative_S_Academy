{{--
    The Profile tab's edit dialogs, one per card. Personal, Payment receiving and Identity are shared with affiliates
    (admin.people.partials.edit-dialogs); the Professional dialog is the instructor's own. They live in the show
    page's Alpine scope: edit = 'personal' | 'payment' | 'identity' | 'professional' opens one. Each form sends
    _section, so after a validation error the same dialog opens again with the typed values (old()).
--}}
@php
    $section = old('_section');
    $was = fn (string $s, string $field, $current) => $section === $s ? old($field) : $current;
    $route = fn (string $s) => route('admin.instructors.details', [$instructor, $s]);
@endphp

@include('admin.people.partials.edit-dialogs', ['user' => $instructor, 'details' => $profile, 'route' => $route, 'was' => $was])

{{-- Professional: title and bio (the instructor's Settings fields) + the profile's work details --}}
<x-admin.dialog show="edit === 'professional'" close="edit = null" title="'Edit professional details'" maxWidth="max-w-3xl">
    <form method="POST" action="{{ $route('professional') }}" class="space-y-4">
        @csrf @method('PATCH')
        <input type="hidden" name="_section" value="professional">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-admin.input name="designation" id="edit-designation" label="Title" :value="$instructor->designation" placeholder="e.g. Senior Laravel Developer" />
            <x-admin.input name="company" id="edit-company" label="Company" :value="$profile->company" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-admin.input name="experience_years" id="edit-experience" type="number" min="0" max="60" label="Years of experience" :value="$profile->experience_years" />
            <x-admin.input name="social_url" id="edit-social" type="url" label="Social profile" :value="$profile->social_url" placeholder="https://" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-admin.input name="portfolio_url" id="edit-portfolio" type="url" label="Portfolio" :value="$profile->portfolio_url" placeholder="https://" />
            <x-admin.input name="demo_url" id="edit-demo" type="url" label="Teaching demo" :value="$profile->demo_url" placeholder="https://" />
        </div>
        <x-admin.textarea name="skills" id="edit-skills" label="Professional skills" :value="$profile->skills" rows="2" />
        <x-admin.textarea name="teach_subjects" id="edit-teach" label="Can teach" :value="$profile->teach_subjects" rows="2" />
        <x-admin.textarea name="bio" id="edit-bio" label="Bio" :value="$instructor->bio" rows="3" />
        <div class="flex justify-end gap-2 pt-2">
            <x-admin.button variant="secondary" @click="edit = null">Cancel</x-admin.button>
            <x-admin.button type="submit">Save</x-admin.button>
        </div>
    </form>
</x-admin.dialog>
