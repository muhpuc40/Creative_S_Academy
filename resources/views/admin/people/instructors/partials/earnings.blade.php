{{--
    Earnings tab: their money in 4 cards (the same on the Payouts tab), then every share they got when an admin
    settled a batch's Instructor fund. The class counts are those of that day.
--}}
@include('admin.people.partials.money-cards')

<x-admin.card title="Earnings" :padded="false">
    @if ($earnings->isEmpty())
        <x-admin.empty-state icon="wallet" title="No earnings yet" message="Their share appears each time you settle a batch's Instructor fund." />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap [&_td:not(:first-child)]:pl-2! [&_th:not(:first-child)]:pl-2!">
            <x-slot:head>
                <th>Date</th>
                <th>Batch</th>
                <th>Code</th>
                <th class="text-right!">Live</th>
                <th class="text-right!">Recorded</th>
                <th>Note</th>
                <th>Shared by</th>
                <th class="text-right!">Amount</th>
                <th>Status</th>
            </x-slot:head>
            @foreach ($earnings as $earning)
                @php($batch = $earning->batch)
                <tr>
                    <td class="whitespace-nowrap text-slate-500">{{ $earning->created_at->format('d M Y') }}</td>
                    <td class="whitespace-nowrap">
                        @if ($batch && ! $batch->trashed())
                            <a href="{{ route('admin.batches.show', $batch) }}#fund" class="font-medium text-indigo-600 hover:text-indigo-500">{{ $batch->name }}</a>
                        @else
                            <span class="font-medium text-slate-900">{{ $batch?->name ?? 'Deleted batch' }}</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-slate-500">{{ $batch?->code ?? '—' }}</td>
                    <td class="text-right">{{ $earning->live_count }}</td>
                    <td class="text-right">{{ $earning->recorded_count }}</td>
                    <td class="min-w-32 wrap-anywhere max-sm:min-w-52 max-sm:whitespace-normal!">{{ $earning->settlement?->note ?? '—' }}</td>
                    <td class="whitespace-nowrap">{{ $earning->settlement?->settledBy?->name ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right font-medium text-slate-900">Tk {{ number_format((float) $earning->amount, 2) }}</td>
                    <td class="whitespace-nowrap">
                        @if ($earning->displayStatus() === 'on_hold')
                            <x-admin.badge color="blue">On hold</x-admin.badge>
                            <p class="mt-1 text-xs text-slate-400">Until {{ $earning->available_at->format('d M Y') }}</p>
                        @else
                            <x-admin.badge color="green">Available</x-admin.badge>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>

@if ($earnings->hasPages())
    <div class="mt-4">{{ $earnings->links() }}</div>
@endif
