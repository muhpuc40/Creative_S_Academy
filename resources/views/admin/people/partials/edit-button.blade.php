{{-- The pencil in a details card's header; opens that card's edit dialog (the page's Alpine "edit" state). --}}
<button type="button" @click="edit = '{{ $section }}'" class="rounded-lg p-1.5 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600"
        title="Edit" aria-label="Edit {{ $label ?? $section }}">
    <x-admin.icon name="edit" class="size-4" />
</button>
