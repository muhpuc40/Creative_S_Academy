{{--
  <x-admin.stat-card label="Students" :value="$stats['students']" icon="users" hint="All time" />
  compact: smaller padding, icon and number, for 5 cards in one row (e.g. money amounts).
--}}
@props(['label', 'value', 'icon' => 'activity', 'hint' => null, 'compact' => false])
@php($shown = is_numeric($value) ? number_format($value) : $value)
<div {{ $attributes->merge(['class' => 'flex items-center rounded-xl bg-white shadow-sm ring-1 ring-slate-900/5 ' . ($compact ? 'gap-3 p-4' : 'gap-4 p-5')]) }}>
    <span @class(['flex shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600', 'size-10' => $compact, 'size-12' => ! $compact])>
        <x-admin.icon :name="$icon" @class(['size-5' => $compact, 'size-6' => ! $compact]) />
    </span>
    <div class="min-w-0">
        <p class="truncate text-sm text-slate-500">{{ $label }}</p>
        <p @class(['font-semibold text-slate-900', 'truncate text-xl' => $compact, 'text-2xl' => ! $compact]) title="{{ $shown }}">{{ $shown }}</p>
        @if ($hint) <p class="truncate text-xs text-slate-400">{{ $hint }}</p> @endif
    </div>
</div>
