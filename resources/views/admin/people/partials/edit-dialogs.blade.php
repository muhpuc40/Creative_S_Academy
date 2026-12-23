{{--
    The edit dialogs that affiliates and instructors share on their Profile tab: Personal (with the photo), Payment
    receiving and Identity. They live in the show page's Alpine scope: edit = 'personal' | 'payment' | 'identity' opens
    one. Each form sends _section, so after a validation error the same dialog opens again with the typed values.
    @include('admin.people.partials.edit-dialogs', ['user' => $instructor, 'details' => $profile, 'route' => $route, 'was' => $was])
    $route(section) = the dialog's PATCH url; $was(section, field, current) = old() for that dialog, else current.
--}}
{{-- Personal (with the photo) --}}
<x-admin.dialog show="edit === 'personal'" close="edit = null" title="'Edit personal details'" maxWidth="max-w-3xl">
    <form method="POST" action="{{ $route('personal') }}" enctype="multipart/form-data">
        @csrf @method('PATCH')
        <input type="hidden" name="_section" value="personal">
        <div class="grid gap-6 sm:grid-cols-[12rem_1fr]">
            @include('admin.people.partials.avatar-field', ['name' => $user->name, 'url' => $user->avatarUrl()])

            <div class="min-w-0 space-y-4">
                <x-admin.input name="name" id="edit-name" label="Full name" :value="$user->name" required />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.input name="email" id="edit-email" type="email" label="Email" :value="$user->email" required />
                    <x-admin.input name="phone" id="edit-phone" label="Mobile" :value="$user->phone" placeholder="01XXXXXXXXX" required />
                </div>
                <x-admin.textarea name="address" id="edit-address" label="Present address" :value="$details->address" rows="2" />
                <x-admin.input name="district" id="edit-district" label="District" :value="$details->district" />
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
          x-data="{ method: {{ \Illuminate\Support\Js::from($was('payment', 'payout_method', $details->payout_method) ?? '') }} }">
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
                        @foreach ($details::MFS_PROVIDERS as $provider)
                            <option value="{{ $provider }}" @selected($was('payment', 'payout_provider', $details->payout_provider) === $provider)>{{ $provider }}</option>
                        @endforeach
                    </select>
                    @error('payout_provider') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <x-admin.input name="payout_account" id="edit-account-mfs" label="Mobile banking number" :value="$details->payout_account" />
            </div>
        </template>

        <template x-if="method === 'bank'">
            <div class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.input name="payout_provider" id="edit-bank" label="Bank name" :value="$details->payout_method === 'bank' ? $details->payout_provider : null" />
                    <x-admin.input name="payout_branch" id="edit-branch" label="Branch name" :value="$details->payout_branch" />
                </div>
                <x-admin.input name="payout_account" id="edit-account-bank" label="Account number" :value="$details->payout_account" />
            </div>
        </template>

        <div x-show="method !== ''">
            <x-admin.input name="payout_account_name" id="edit-account-name" label="Account holder name" :value="$details->payout_account_name" />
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
            <x-admin.select name="id_type" id="edit-id-type" label="Document" :value="$details->id_type">
                <option value="">Not set</option>
                @foreach ($details::ID_TYPES as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
            <x-admin.input name="id_number" id="edit-id-number" label="Number" :value="$details->id_number" />
        </div>
        <x-admin.input name="id_document" id="edit-id-document" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf"
            :label="$details->id_documents ? 'Replace ID document' : 'ID document'"
            hint="JPG, PNG, WEBP or PDF, up to 5 MB. {{ $details->id_documents ? 'Leave empty to keep the current file.' : '' }}" />
        <div class="flex justify-end gap-2 pt-2">
            <x-admin.button variant="secondary" @click="edit = null">Cancel</x-admin.button>
            <x-admin.button type="submit">Save</x-admin.button>
        </div>
    </form>
</x-admin.dialog>
