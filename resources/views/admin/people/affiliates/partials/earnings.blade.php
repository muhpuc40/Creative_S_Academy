{{--
    Earnings tab: all-time totals (the same numbers as their panel: balance = available commissions minus
    payouts asked for or paid), then every commission: one per verified payment of a course sold through
    them (full payment or each installment), on hold until its date, then available.
--}}
@php
    // money as stored (2 decimals), so every amount here matches the database and the affiliate panel
    $tk = fn ($value) => 'Tk ' . number_format((float) $value, 2);
    $statusColors = ['on_hold' => 'blue', 'available' => 'green'];
@endphp
<div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-5 max-sm:[&>div]:p-3 max-sm:[&>div>span]:size-9 max-sm:[&>div:last-child]:col-span-2 max-sm:[&_p]:whitespace-normal max-sm:[&>div]:gap-2 max-sm:[&_p.font-semibold]:text-base">
    <x-admin.stat-card compact label="Sales" :value="$earnings['sales']" icon="credit-card" hint="Courses bought" />
    <x-admin.stat-card compact label="Total earned" :value="$tk($earnings['total'])" icon="wallet" />
    <x-admin.stat-card compact label="On hold" :value="$tk($earnings['on_hold'])" icon="clock" hint="Not ready yet" />
    <x-admin.stat-card compact label="Balance" :value="$tk($earnings['available'])" icon="check-circle"
        :hint="$earnings['requested'] > 0 ? $tk($earnings['requested']) . ' requested' : null" />
    <x-admin.stat-card compact label="Paid out" :value="$tk($earnings['paid'])" icon="send" />
</div>

<x-admin.card title="Commissions" :padded="false">
    @if ($commissions->isEmpty())
        <x-admin.empty-state icon="wallet" title="No commissions yet" message="A commission appears each time a payment from a student they referred is verified." />
    @else
        <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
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
                    <td class="text-slate-700 max-sm:min-w-52 max-sm:whitespace-normal!">{{ $conversion?->orderItem?->course?->title ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right text-slate-500">
                        {{ $tk($commission->base_amount) }}
                        <p class="text-xs text-slate-400">{{ $commission->installment?->title }}</p>
                    </td>
                    <td class="whitespace-nowrap text-right">
                        <span class="font-medium text-slate-900">{{ $tk($commission->amount) }}</span>
                        <p class="text-xs text-slate-400">{{ $rate }}</p>
                    </td>
                    <td class="whitespace-nowrap">
                        <x-admin.badge :color="$statusColors[$status]">{{ \App\Models\AffiliateCommission::DISPLAY_STATUSES[$status] }}</x-admin.badge>
                        @if ($status === 'on_hold' && $commission->available_at)
                            <p class="mt-1 text-xs text-slate-400">Until {{ $commission->available_at->format('d M Y') }}</p>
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
