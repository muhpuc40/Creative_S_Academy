{{--
    Profile tab: the Complete profile details ($profile may be an empty row); each card has an edit dialog.
    Personal across the full width (photo left, details in two columns), then Identity | Payment receiving,
    then the Affiliate work plan across the full width.
--}}
@php($documentUrl = route('admin.affiliates.document', $affiliate))
<div class="space-y-6">
    @include('admin.people.partials.profile-personal', ['user' => $affiliate, 'details' => $profile, 'editable' => true, 'wide' => true, 'extra' => ['Ref code' => $profile->ref_code]])

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        @include('admin.people.partials.profile-payment-identity', ['details' => $profile, 'documentUrl' => $documentUrl, 'editable' => true, 'cards' => ['identity']])
        @include('admin.people.partials.profile-payment-identity', ['details' => $profile, 'editable' => true, 'cards' => ['payment']])
    </div>

    <x-admin.card title="Affiliate work plan">
        <x-slot:actions>@include('admin.people.partials.edit-button', ['section' => 'work', 'label' => 'work plan and links'])</x-slot:actions>
        @if ($profile->work_plan)
            <p class="text-sm leading-6 text-slate-700">{!! nl2br(e($profile->work_plan)) !!}</p>
        @else
            <p class="text-sm text-slate-500">Not filled in yet.</p>
        @endif

        <h3 class="mt-5 text-sm font-semibold text-slate-900">Promotional links</h3>
        @forelse ($profile->promo_links ?? [] as $url)
            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"
               class="mt-2 flex items-center gap-2 break-all text-sm text-indigo-600 hover:underline">
                <x-admin.icon name="link" class="size-4 shrink-0" /> {{ $url }}
            </a>
        @empty
            <p class="mt-2 text-sm text-slate-500">None yet.</p>
        @endforelse
    </x-admin.card>
</div>

@include('admin.people.affiliates.partials.edit-dialogs')
