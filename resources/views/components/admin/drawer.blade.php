{{--
  A panel that slides in from the right; its open/closed state lives in the PARENT Alpine scope (like x-admin.dialog).

  <div x-data="{ open: false }">
      <x-admin.drawer show="open" close="open = false" title="'Batch details'"> ... </x-admin.drawer>
  </div>

  show / close / title are Alpine expressions (not plain text). The body scrolls; the header stays.
--}}
@props(['show' => 'open', 'close' => 'open = false', 'title' => "''", 'maxWidth' => 'max-w-2xl'])
<div x-show="{{ $show }}" x-cloak
     x-effect="document.body.classList.toggle('overflow-hidden', {{ $show }})"
     @keydown.escape.window="{{ $close }}"
     class="fixed inset-0 z-[60]" role="dialog" aria-modal="true">
    <div x-show="{{ $show }}" x-transition.opacity class="fixed inset-0 bg-slate-900/50" @click="{{ $close }}"></div>

    <div x-show="{{ $show }}"
         x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
         x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
         class="fixed inset-y-0 right-0 flex w-full {{ $maxWidth }} flex-col bg-slate-50 shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-4">
            <h3 class="truncate text-base font-semibold text-slate-900" x-text="{{ $title }}"></h3>
            <button type="button" class="rounded-md p-1 text-slate-400 hover:text-slate-600" @click="{{ $close }}" aria-label="Close">
                <x-admin.icon name="x" />
            </button>
        </div>
        <div class="flex-1 overflow-y-auto px-6 py-5 text-sm text-slate-700">{{ $slot }}</div>
    </div>
</div>
