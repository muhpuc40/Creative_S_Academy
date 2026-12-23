{{--
    The Profile tab's edit dialogs, one per card. Personal, Payment receiving and Identity are shared with instructors
    (admin.people.partials.edit-dialogs); the Work plan dialog is the affiliate's own. They live in the show page's
    Alpine scope: edit = 'personal' | 'payment' | 'identity' | 'work' opens one. Each form sends _section, so after a
    validation error the same dialog opens again with the typed values (old()).
--}}
@php
    $section = old('_section');
    $was = fn (string $s, string $field, $current) => $section === $s ? old($field) : $current;
    $route = fn (string $s) => route('admin.affiliates.details', [$affiliate, $s]);
    $links = $section === 'work' ? array_values(array_filter((array) old('promo_links', []), 'filled')) : ($profile->promo_links ?? []);
@endphp

@include('admin.people.partials.edit-dialogs', ['user' => $affiliate, 'details' => $profile, 'route' => $route, 'was' => $was])

{{-- Work plan and promotional links --}}
<x-admin.dialog show="edit === 'work'" close="edit = null" title="'Edit work plan and links'" maxWidth="max-w-xl">
    <form method="POST" action="{{ $route('work') }}" class="space-y-4"
          x-data="{ links: {{ \Illuminate\Support\Js::from($links ?: ['']) }}, max: {{ \App\Services\People\ProfileDetailsService::MAX_PROMO_LINKS }} }">
        @csrf @method('PATCH')
        <input type="hidden" name="_section" value="work">
        <x-admin.textarea name="work_plan" id="edit-work-plan" label="How do they plan to promote the academy?" :value="$profile->work_plan" rows="5" />

        <div>
            <p class="mb-1.5 text-sm font-medium text-slate-700">Promotional links</p>
            <div class="space-y-2">
                <template x-for="(link, i) in links" :key="i">
                    <div class="flex items-center gap-2">
                        <input type="url" name="promo_links[]" x-model="links[i]" placeholder="https://"
                               class="block w-full rounded-lg border-0 px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 focus:outline-none">
                        <button type="button" @click="links.splice(i, 1); if (! links.length) links.push('')"
                                class="rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Remove link">
                            <x-admin.icon name="trash" class="size-4" />
                        </button>
                    </div>
                </template>
            </div>
            <button type="button" x-show="links.length < max" @click="links.push('')"
                    class="mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-500">
                <x-admin.icon name="plus" class="size-4" /> Add link
            </button>
            @foreach ($errors->get('promo_links*') as $messages)
                <p class="mt-1.5 text-xs text-red-600">{{ $messages[0] }}</p>
            @endforeach
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <x-admin.button variant="secondary" @click="edit = null">Cancel</x-admin.button>
            <x-admin.button type="submit">Save</x-admin.button>
        </div>
    </form>
</x-admin.dialog>
