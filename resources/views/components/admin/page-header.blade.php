{{--
  <x-admin.page-header title="Students" description="All registered students"> <x-admin.button href="...">Add</x-admin.button> </x-admin.page-header>
  Optional <x-slot:badges> shows badges beside the title.
  Add `inline` to keep the button on the title's line on mobile too (description goes below, full width).
--}}
@props(['title', 'description' => null, 'inline' => false])
<div @class([
    'mb-6 flex sm:flex-row sm:items-center sm:justify-between',
    'flex-col gap-3' => ! $inline,
    'flex-wrap items-center justify-between gap-x-3 sm:flex-nowrap sm:gap-3' => $inline,
])>
    <div @class(['contents sm:block' => $inline])>
        @isset($badges)
            <div @class(['flex flex-wrap items-center gap-x-3 gap-y-2', 'min-w-0 flex-1' => $inline])>
                <h1 class="text-2xl font-semibold text-slate-900">{{ $title }}</h1>
                <div class="flex flex-wrap items-center gap-2">{{ $badges }}</div>
            </div>
        @else
            <h1 @class(['text-2xl font-semibold text-slate-900', 'min-w-0 flex-1' => $inline])>{{ $title }}</h1>
        @endisset
        @if ($description)
            <p @class(['mt-1 text-sm text-slate-500', 'order-last basis-full' => $inline])>{{ $description }}</p>
        @endif
    </div>
    @if (! $slot->isEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
