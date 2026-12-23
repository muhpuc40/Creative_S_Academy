<x-admin.card :padded="false">
    @if ($student->payments->isEmpty())
        <x-admin.empty-state icon="inbox" title="No payments" message="Payments appear here when the student sends one." />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
            <x-slot:head>
                <th>Date</th>
                <th class="text-center!">Amount</th>
                <th>Method</th>
                <th>TrxID</th>
                <th>Status</th>
                <th>Verified by</th>
            </x-slot:head>
            @foreach ($student->payments as $payment)
                @php $color = ['pending' => 'amber', 'verified' => 'green', 'rejected' => 'red'][$payment->status->value] ?? 'gray'; @endphp
                <tr class="cursor-pointer hover:bg-slate-50" onclick="window.location='{{ route('admin.payments.show', $payment) }}'">
                    <td class="whitespace-nowrap"><a href="{{ route('admin.payments.show', $payment) }}" class="text-indigo-600 hover:text-indigo-500">{{ $payment->created_at->format('d M Y, h:i A') }}</a></td>
                    <td class="whitespace-nowrap text-center font-medium text-slate-900">Tk {{ number_format((float) $payment->amount) }}</td>
                    <td class="text-slate-600">{{ $payment->provider ?: (['mfs' => 'Mobile banking', 'cash' => 'Cash', 'bank' => 'Bank transfer'][$payment->method->value] ?? ucfirst($payment->method->value)) }}</td>
                    <td class="whitespace-nowrap font-mono text-xs text-slate-600">{{ $payment->trx_id ?? '—' }}</td>
                    <td><x-admin.badge :color="$color">{{ ucfirst($payment->status->value) }}</x-admin.badge></td>
                    <td class="whitespace-nowrap text-slate-600">{{ $payment->verifier?->name ?? '—' }}</td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>
