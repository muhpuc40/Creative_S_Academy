{{--
    The Profile tab's edit dialogs, one per card. They live in the show page's Alpine scope: edit = 'personal' |
    'payment' | 'identity' | 'work' opens one. Each form sends _section, so after a validation error the same dialog
    opens again with the typed values (old()).
--}}
@php
    $section = old('_section');
    $was = fn (string $s, string $field, $current) => $section === $s ? old($field) : $current;
    $route = fn (string $s) => route('admin.affiliates.details', [$affiliate, $s]);
    $links = $section === 'work' ? array_values(array_filter((array) old('promo_links', []), 'filled')) : ($profile->promo_links ?? []);
@endphp

{{-- Personal (with the photo) --}}
<x-admin.dialog show="edit === 'personal'" close="edit = null" title="'Edit personal details'" maxWidth="max-w-3xl">
    <form method="POST" action="{{ $route('personal') }}" enctype="multipart/form-data">
        @csrf @method('PATCH')
        <input type="hidden" name="_section" value="personal">
        <div class="grid gap-6 sm:grid-cols-[12rem_1fr]">
            @include('admin.people.partials.avatar-field', ['name' => $affiliate->name, 'url' => $affiliate->avatarUrl()])

            <div class="min-w-0 space-y-4">
                <x-admin.input name="name" id="edit-name" label="Full name" :value="$affiliate->name" required />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.input name="email" id="edit-email" type="email" label="Email" :value="$affiliate->email" required />
                    <x-admin.input name="phone" id="edit-phone" label="Mobile" :value="$affiliate->phone" placeholder="01XXXXXXXXX" required />
                </div>
                <x-admin.textarea name="address" id="edit-address" label="Present address" :value="$profile->address" rows="2" />
                <x-admin.input name="district" id="edit-district" label="District" :value="$profile->district" />
            </div>
        </div>
        <div class="flex justify-end gap-2 pt-5">
            <x-admin.button variant="secondary" @click="edit = null">Cancel</x-admin.button>
            <x-admin.button type="submit">Save</x-admin.button>
        </div>
    </form>
</x-admin.dialog>

{{-- Payment receiving --}}
<x-admin.dialog show="edit === 'payment'" close="edit = null" title="'Edit payment receiving'" maxWidth="max-w-xl">
    <form method="POST" action="{{ $route('payment') }}" class="space-y-4"
          x-data="{ method: {{ \Illuminate\Support\Js::from($was('payment', 'payout_method', $profile->payout_method) ?? '') }} }">
        @csrf @method('PATCH')
        <input type="hidden" name="_section" value="payment">
        <div>
            <label for="edit-payout-method" class="mb-1.5 block text-sm font-medium text-slate-700">Method</label>
            <select id="edit-payout-method" name="payout_method" x-model="method"
                    class="block w-full rounded-lg border-0 px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 focus:outline-none">
                <option value="">Not set</option>
                <option value="mfs">Mobile banking</option>
                <option value="bank">Bank transfer</option>
            </select>
            @error('payout_method') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>

        <template x-if="method === 'mfs'">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="edit-provider-mfs" class="mb-1.5 block text-sm font-medium text-slate-700">Provider</label>
                    <select id="edit-provider-mfs" name="payout_provider"
                            class="block w-full rounded-lg border-0 px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 focus:outline-none">
                        @foreach (\App\Models\AffiliateProfile::MFS_PROVIDERS as $provider)
                            <option value="{{ $provider }}" @selected($was('payment', 'payout_provider', $profile->payout_provider) === $provider)>{{ $provider }}</option>
                        @endforeach
                    </select>
                    @error('payout_provider') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <x-admin.input name="payout_account" id="edit-account-mfs" label="Mobile banking number" :value="$profile->payout_account" />
            </div>
        </template>

        <template x-if="method === 'bank'">
            <div class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.input name="payout_provider" id="edit-bank" label="Bank name" :value="$profile->payout_method === 'bank' ? $profile->payout_provider : null" />
                    <x-admin.input name="payout_branch" id="edit-branch" label="Branch name" :value="$profile->payout_branch" />
                </div>
                <x-admin.input name="payout_account" id="edit-account-bank" label="Account number" :value="$profile->payout_account" />
            </div>
        </template>

        <div x-show="method !== ''">
            <x-admin.input name="payout_account_name" id="edit-account-name" label="Account holder name" :value="$profile->payout_account_name" />
        </div>
        <p x-show="method === ''" class="text-xs text-slate-500">Saving with "Not set" clears the payment details.</p>

        <div class="flex justify-end gap-2 pt-2">
            <x-admin.button variant="secondary" @click="edit = null">Cancel</x-admin.button>
            <x-admin.button type="submit">Save</x-admin.button>
        </div>
    </form>
</x-admin.dialog>

{{-- Identity --}}
<x-admin.dialog show="edit === 'identity'" close="edit = null" title="'Edit identity'" maxWidth="max-w-xl">
    <form method="POST" action="{{ $route('identity') }}" enctype="multipart/form-data" class="space-y-4">
        @csrf @method('PATCH')
        <input type="hidden" name="_section" value="identity">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-admin.select name="id_type" id="edit-id-type" label="Document" :value="$profile->id_type">
                <option value="">Not set</option>
                @foreach (\App\Models\AffiliateProfile::ID_TYPES as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
            <x-admin.input name="id_number" id="edit-id-number" label="Number" :value="$profile->id_number" />
        </div>
        <x-admin.input name="id_document" id="edit-id-document" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf"
            :label="$profile->id_documents ? 'Replace ID document' : 'ID document'"
            hint="JPG, PNG, WEBP or PDF, up to 5 MB. {{ $profile->id_documents ? 'Leave empty to keep the current file.' : '' }}" />
        <div class="flex justify-end gap-2 pt-2">
            <x-admin.button variant="secondary" @click="edit = null">Cancel</x-admin.button>
            <x-admin.button type="submit">Save</x-admin.button>
        </div>
    </form>
</x-admin.dialog>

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
