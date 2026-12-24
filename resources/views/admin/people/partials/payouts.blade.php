{{--
    Payouts tab of an affiliate or instructor: the money cards and their payout requests, history only.
    Requests are paid / rejected on Sales > Payouts (View opens it there, with the TrxID and note).
    @include('admin.people.partials.payouts', ['type' => 'affiliate'])
--}}
@php
    $colors = ['requested' => 'amber', 'paid' => 'green', 'rejected' => 'red', 'cancelled' => 'gray'];
@endphp
@include('admin.people.partials.money-cards')

<x-admin.card title="Payout history" :padded="false">
    @if ($payouts->isEmpty())
        <x-admin.empty-state icon="send" title="No payouts yet" message="A payout shows up here when they ask for their balance." />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap [&_td:not(:first-child)]:pl-2! [&_th:not(:first-child)]:pl-2!">
            <x-slot:head>
                <th>Requested</th>
                <th class="text-right!">Amount</th>
                <th>Status</th>
                <th>Sent via</th>
                <th>Sent to</th>
                <th>Decided</th>
                <th>Decided by</th>
                <th class="text-right!">Actions</th>
            </x-slot:head>
            @foreach ($payouts as $payout)
                @php
                    $decidedAt = $payout->paid_at ?? $payout->rejected_at ?? $payout->cancelled_at;
                    $decidedBy = $payout->paidBy?->name ?? $payout->rejectedBy?->name ?? ($payout->cancelled_at ? ucfirst($type) : null);
                @endphp
                <tr>
                    <td class="whitespace-nowrap text-slate-500">{{ $payout->requested_at->format('d M Y') }}</td>
                    <td class="whitespace-nowrap text-right font-medium text-slate-900">Tk {{ number_format((float) $payout->amount, 2) }}</td>
                    <td><x-admin.badge :color="$colors[$payout->status->value]">{{ $payout->status->label() }}</x-admin.badge></td>
                    <td class="whitespace-nowrap">{{ $payout->payout_provider ?? '—' }}</td>
                    <td class="whitespace-nowrap">{{ $payout->payout_account ?? '—' }}</td>
                    <td class="whitespace-nowrap">{{ $decidedAt?->format('d M Y') ?? '—' }}</td>
                    <td class="whitespace-nowrap">{{ $decidedBy ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right">
                        <x-admin.button :href="route('admin.payout-requests.show', [$type, $payout->id])" variant="secondary" size="sm">View</x-admin.button>
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>

@if ($payouts->hasPages())
    <div class="mt-4">{{ $payouts->links() }}</div>
@endif
