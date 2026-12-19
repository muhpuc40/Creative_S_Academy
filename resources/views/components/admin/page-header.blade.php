{{--
  <x-admin.page-header title="Students" description="All registered students"> <x-admin.button href="...">Add</x-admin.button> </x-admin.page-header>
  Optional <x-slot:badges> shows badges beside the title.
--}}
@props(['title', 'description' => null])
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        @isset($badges)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h1 class="text-2xl font-semibold text-slate-900">{{ $title }}</h1>
                <div class="flex flex-wrap items-center gap-2">{{ $badges }}</div>
            </div>
        @else
            <h1 class="text-2xl font-semibold text-slate-900">{{ $title }}</h1>
        @endisset
        @if ($description)
            <p class="mt-1 text-sm text-slate-500">{{ $description }}</p>
        @endif
    </div>
    @if (! $slot->isEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
