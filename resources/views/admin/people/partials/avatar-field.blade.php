{{--
    Photo picker for People forms (add / profile). Square preview, Upload / Change / Remove.
    @include('admin.people.partials.avatar-field', ['name' => $user?->name, 'url' => $user?->avatarUrl()])
--}}
<div class="flex flex-col rounded-xl bg-slate-50 p-4 ring-1 ring-slate-900/5"
    x-data="{ preview: {{ \Illuminate\Support\Js::from($url ?? null) }}, removed: false }">
    <div class="w-full overflow-hidden rounded-lg bg-white ring-1 ring-slate-200 max-sm:mx-auto max-sm:w-32">
        <template x-if="preview">
            <img :src="preview" alt="Photo" class="aspect-square h-auto w-full object-cover">
        </template>
        <template x-if="!preview">
            <span class="flex aspect-square w-full items-center justify-center bg-indigo-600 text-6xl font-semibold uppercase text-white">{{ mb_substr($name ?: '?', 0, 1) }}</span>
        </template>
    </div>

    <div class="mt-4 flex flex-wrap justify-center gap-2">
        <label class="cursor-pointer rounded-lg bg-white px-3 py-1.5 text-xs font-medium text-slate-700 ring-1 ring-inset ring-slate-300 hover:bg-slate-50">
            <span x-text="preview ? 'Change photo' : 'Upload photo'"></span>
            <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp" class="hidden"
                @change="if ($event.target.files[0]) { preview = URL.createObjectURL($event.target.files[0]); removed = false }">
        </label>
        <button type="button" x-show="preview"
            @click="preview = null; removed = true; $root.querySelector('input[name=avatar]').value = ''"
            class="rounded-lg px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">Remove</button>
    </div>
    <p class="mt-1.5 text-center text-xs text-slate-500">JPG, PNG or WebP · max 2 MB.</p>

    <input type="hidden" name="remove_avatar" :value="removed ? '1' : '0'">
    @error('avatar')
        <p class="mt-2 text-center text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>
