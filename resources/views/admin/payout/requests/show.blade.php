{{-- Sales > Payouts > one request: decide it while it waits, else how it ended; and whose it is. --}}
@php
    $tk = fn ($value) => 'Tk ' . number_format((float) $value, 2);
    $status = $payout->status->value;
    $color = ['requested' => 'amber', 'paid' => 'green', 'rejected' => 'red', 'cancelled' => 'gray'][$status];
    $history = route($type === 'affiliate' ? 'admin.affiliates.show' : 'admin.instructors.show', $owner) . '#payouts';
    $when = fn ($date) => $date?->format('d M Y, h:i A');
    $result = match ($status) {
        'paid' => ['Amount' => $tk($payout->amount), 'TrxID' => $payout->trx_id, 'Paid on' => $when($payout->paid_at), 'Paid by' => $payout->paidBy?->name,
            'Method' => \App\Enums\PaymentMethod::tryFrom((string) $payout->payout_method)?->label(),
            'Sent to' => trim($payout->payout_provider . ' ' . $payout->payout_account) ?: null, 'Account holder' => $payout->payout_account_name]
            + ($payout->payout_branch ? ['Branch' => $payout->payout_branch] : []) + ($payout->note ? ['Note' => $payout->note] : []),
        'rejected' => ['Amount' => $tk($payout->amount), 'Reason' => $payout->reject_reason, 'Rejected on' => $when($payout->rejected_at), 'Rejected by' => $payout->rejectedBy?->name],
        'cancelled' => ['Amount' => $tk($payout->amount), 'Cancelled by them on' => $when($payout->cancelled_at)],
        default => [],
    };
@endphp
<x-admin.layout title="Payout request">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-x-3 gap-y-1 sm:flex-nowrap sm:gap-3">
        <div class="contents min-w-0 sm:block">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-2 sm:gap-3">
                <h1 class="text-2xl font-semibold text-slate-900">{{ $owner->name }}</h1>
                <x-admin.badge :color="$color">{{ $payout->status->label() }}</x-admin.badge>
            </div>
            <p class="order-last mt-1 basis-full text-sm text-slate-500">{{ ucfirst($type) }} payout, requested {{ $when($payout->requested_at) }}</p>
        </div>
        <x-admin.back-button :fallback="route('admin.payout-requests.index')" class="shrink-0 max-sm:px-3" />
    </div>

    {{-- side by side on desktop, same height --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        @if ($status === 'requested')
            @include('admin.people.partials.payout-request')
        @else
            <x-admin.card title="Payout"><x-admin.info-list :items="$result" /></x-admin.card>
        @endif

        <x-admin.card :title="ucfirst($type)">
            @unless ($owner->trashed())
                <x-slot:actions><x-admin.button :href="$history" variant="secondary" size="sm">View payment history</x-admin.button></x-slot:actions>
            @endunless
            <x-admin.info-list :items="[
                'Name' => $owner->name,
                'Mobile' => $owner->phone,
                'Email' => $owner->email,
                'Total earned' => $tk($money['earned']),
                'Paid out so far' => $tk($money['paid']),
                'Balance left' => $tk($money['available']),
            ]" />
        </x-admin.card>
    </div>
</x-admin.layout>
