{{--
  Affiliate / instructor details page: the Payment receiving and Identity cards (filled in from Complete profile).
  @include('admin.people.partials.profile-payment-identity', ['details' => $profile, 'documentUrl' => route(...)])
  $details = the profile row (affiliate_profiles / instructor_profiles).
  editable: pencils in the headers open the page's "payment" / "identity" edit dialogs.
  cards: ['payment'] or ['identity'] to show just one (default both), e.g. to place them in different columns.
--}}
@php
    $method = \App\Enums\PaymentMethod::tryFrom((string) $details->payout_method);
    $isBank = $details->payout_method === 'bank';
    $cards ??= ['payment', 'identity'];
@endphp

@if (in_array('payment', $cards))
    <x-admin.card title="Payment receiving">
        @if (! empty($editable))
            <x-slot:actions>@include('admin.people.partials.edit-button', ['section' => 'payment', 'label' => 'payment receiving'])</x-slot:actions>
        @endif
        <x-admin.info-list :items="array_merge(
            ['Method' => $method?->label()],
            $isBank
                ? ['Bank' => $details->payout_provider, 'Branch' => $details->payout_branch, 'Account number' => $details->payout_account]
                : ['Provider' => $details->payout_provider, 'Mobile banking number' => $details->payout_account],
            ['Account holder' => $details->payout_account_name],
        )" />
    </x-admin.card>
@endif

@if (in_array('identity', $cards))
    <x-admin.card title="Identity">
        @if (! empty($editable))
            <x-slot:actions>@include('admin.people.partials.edit-button', ['section' => 'identity', 'label' => 'identity'])</x-slot:actions>
        @endif
        <x-admin.info-list :items="[
            'Document' => $details->idTypeLabel(),
            'Number' => $details->id_number,
        ]" />
        <div class="mt-3 border-t border-slate-100 pt-3">
            @if ($details->id_documents)
                <x-admin.button :href="$documentUrl" variant="secondary" target="_blank" rel="noopener">
                    <x-admin.icon name="file" class="size-4" /> View ID document
                </x-admin.button>
            @else
                <p class="text-sm text-slate-500">No ID document uploaded yet.</p>
            @endif
        </div>
    </x-admin.card>
@endif
