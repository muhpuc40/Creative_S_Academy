{{-- Affiliate / instructor details page: the Personal card. $user = the account, $details = its profile row.
     @include('admin.people.partials.profile-personal', ['user' => $user, 'details' => $profile, 'editable' => true, 'wide' => true])
     editable: a pencil in the header opens the page's "personal" edit dialog.
     extra: more rows after Mobile, e.g. ['Ref code' => ...].
     wide: a full-width card, photo on the left and the details in two columns on the right;
     otherwise the photo sits on top and the details below it. --}}
@php
    $photo = $user->avatarUrl();
    $items = [
        'Full name' => $user->name,
        'Email' => $user->email,
        'Mobile' => $user->phone,
        ...($extra ?? []),
        'Present address' => $details->address,
        'District' => $details->district,
        'Registered' => $user->created_at->format('d M Y'),
    ];
    $wide = ! empty($wide);
@endphp
<x-admin.card title="Personal">
    @if (! empty($editable))
        <x-slot:actions>@include('admin.people.partials.edit-button', ['section' => 'personal', 'label' => 'personal details'])</x-slot:actions>
    @endif

    <div @class(['flex flex-col gap-6 sm:flex-row sm:items-start' => $wide])>
        <div @class(['flex shrink-0 justify-center', 'mb-4 border-b border-slate-100 pb-5' => ! $wide])>
            @if ($photo)
                <img src="{{ $photo }}" alt="{{ $user->name }}" @class(['rounded-2xl object-cover ring-1 ring-slate-200', 'size-48 max-sm:size-28' => $wide, 'size-28' => ! $wide])>
            @else
                <span @class(['flex items-center justify-center rounded-2xl bg-indigo-600 font-semibold uppercase text-white', 'size-48 text-6xl max-sm:size-28 max-sm:text-4xl' => $wide, 'size-28 text-4xl' => ! $wide])>{{ mb_substr($user->name ?: '?', 0, 1) }}</span>
            @endif
        </div>

        @if ($wide)
            @php([$left, $right] = array_chunk($items, (int) ceil(count($items) / 2), true) + [1 => []])
            <div class="grid min-w-0 flex-1 grid-cols-1 gap-x-10 md:grid-cols-2">
                <x-admin.info-list :items="$left" />
                <x-admin.info-list :items="$right" />
            </div>
        @else
            <x-admin.info-list :items="$items" />
        @endif
    </div>
</x-admin.card>
