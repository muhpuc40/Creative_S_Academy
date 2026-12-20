{{--
    Earnings tab: all-time commission totals, then every commission: one per verified payment of a
    course sold through them (full payment or each installment), same statuses as the affiliate panel.
--}}
@php
    $statusColors = ['on_hold' => 'blue', 'ready' => 'indigo', 'requested' => 'amber', 'paid' => 'green'];
@endphp
<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
    <x-admin.stat-card compact label="Sales" :value="$earnings['sales']" icon="credit-card" hint="Courses bought" />
    <x-admin.stat-card compact label="Total earned" :value="'Tk ' . number_format($earnings['total'])" icon="wallet" />
    <x-admin.stat-card compact label="On hold" :value="'Tk ' . number_format($earnings['on_hold'])" icon="clock" hint="Not ready yet" />
    <x-admin.stat-card compact label="Ready to pay" :value="'Tk ' . number_format($earnings['ready'])" icon="check-circle"
        :hint="$earnings['requested'] > 0 ? 'Tk ' . number_format($earnings['requested']) . ' requested' : null" />
    <x-admin.stat-card compact label="Paid out" :value="'Tk ' . number_format($earnings['paid'])" icon="send" />
</div>

<x-admin.card title="Commissions" :padded="false">
    @if ($commissions->isEmpty())
        <x-admin.empty-state icon="wallet" title="No commissions yet" message="A commission appears each time a payment from a student they referred is verified." />
    @else
        <x-admin.table>
            <x-slot:head>
                <th>Paid on</th>
                <th>Order</th>
                <th>Student</th>
                <th>Course</th>
                <th class="text-right!">Payment</th>
                <th class="text-right!">Commission</th>
                <th>Status</th>
            </x-slot:head>
            @foreach ($commissions as $commission)
                @php
                    $conversion = $commission->conversion;
                    $status = $commission->displayStatus();
                    $rate = $commission->rate_type === \App\Enums\AmountType::Percent
                        ? rtrim(rtrim(number_format((float) $commission->rate_value, 2), '0'), '.') . '%'
                        : 'Flat';
                @endphp
                <tr>
                    <td class="whitespace-nowrap text-slate-500">{{ $commission->created_at->format('d M Y') }}</td>
                    <td class="whitespace-nowrap">
                        @if ($conversion?->order)
                            <a href="{{ route('admin.orders.show', $conversion->order) }}" class="font-medium text-indigo-600 hover:text-indigo-500">{{ $conversion->order->order_no }}</a>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td>
                        @if ($conversion?->student)
                            <a href="{{ route('admin.students.show', $conversion->student) }}" class="font-medium text-slate-900 hover:text-indigo-600">{{ $conversion->student->name }}</a>
                        @else
                            <span class="text-slate-400">Deleted account</span>
                        @endif
                    </td>
                    <td class="text-slate-700">{{ $conversion?->orderItem?->course?->title ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right text-slate-500">
                        Tk {{ number_format((float) $commission->base_amount) }}
                        <p class="text-xs text-slate-400">{{ $commission->installment?->title }}</p>
                    </td>
                    <td class="whitespace-nowrap text-right">
                        <span class="font-medium text-slate-900">Tk {{ number_format((float) $commission->amount) }}</span>
                        <p class="text-xs text-slate-400">{{ $rate }}</p>
                    </td>
                    <td class="whitespace-nowrap">
                        <x-admin.badge :color="$statusColors[$status]">{{ \App\Models\AffiliateCommission::DISPLAY_STATUSES[$status] }}</x-admin.badge>
                        @if ($status === 'on_hold' && $commission->available_at)
                            <p class="mt-1 text-xs text-slate-400">Ready on {{ $commission->available_at->format('d M Y') }}</p>
                        @elseif ($status === 'paid' && $commission->paid_at)
                            <p class="mt-1 text-xs text-slate-400">{{ $commission->paid_at->format('d M Y') }}</p>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-admin.card>

@if ($commissions->hasPages())
    <div class="mt-4">{{ $commissions->links() }}</div>
@endif
