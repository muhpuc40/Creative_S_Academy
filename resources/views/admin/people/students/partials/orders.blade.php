<x-admin.card :padded="false">
    @if ($student->orders->isEmpty())
        <x-admin.empty-state icon="credit-card" title="No orders" message="Orders appear here when the student checks out." />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
            <x-slot:head>
                <th>Order</th>
                <th>Date</th>
                <th>Voucher</th>
                <th class="text-center!">Total</th>
                <th>Status</th>
            </x-slot:head>
            @foreach ($student->orders as $order)
                <tr class="cursor-pointer hover:bg-slate-50" onclick="window.location='{{ route('admin.orders.show', $order) }}'">
                    <td class="whitespace-nowrap"><a href="{{ route('admin.orders.show', $order) }}" class="font-medium text-indigo-600 hover:text-indigo-500">{{ $order->order_no }}</a></td>
                    <td class="whitespace-nowrap text-slate-500">{{ $order->created_at->format('d M Y') }}</td>
                    <td class="whitespace-nowrap">
                        @if ($order->voucher)
                            <span class="font-mono text-xs text-slate-700">{{ $order->voucher->code }}</span>
                            <span class="text-xs text-slate-500">−Tk {{ number_format((float) $order->voucher_discount) }}</span>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-center font-medium text-slate-900">Tk {{ number_format((float) $order->total) }}</td>
                    <td><x-admin.order-status :status="$order->status" /></td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>
