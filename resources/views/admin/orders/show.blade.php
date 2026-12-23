@php
    $dueColors = ['unpaid' => 'amber', 'pending' => 'blue', 'paid' => 'green', 'cancelled' => 'gray'];
    $dueLabels = ['unpaid' => 'Not paid', 'pending' => 'Being verified', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];
    $payColors = ['pending' => 'amber', 'verified' => 'green', 'rejected' => 'red'];
    $tk = fn ($amount) => 'Tk '.number_format((float) $amount, (float) $amount == (int) $amount ? 0 : 2);
@endphp
<x-admin.layout title="Order {{ $order->order_no }}">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-x-3 gap-y-1 sm:flex-nowrap sm:gap-3">
        <div class="contents min-w-0 sm:block">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-2 sm:gap-3">
                <h1 class="text-2xl font-semibold text-slate-900">Order {{ $order->order_no }}</h1>
                <x-admin.order-status :status="$order->status" />
                @if ($order->combo)
                    <x-admin.badge color="indigo">Combo: {{ $order->combo->title }}</x-admin.badge>
                @endif
            </div>
            <p class="order-last mt-1 basis-full text-sm text-slate-500">Placed {{ $order->created_at->format('d M Y, h:i A') }}</p>
        </div>
        <x-admin.back-button :fallback="route('admin.orders.index')" class="shrink-0" />
    </div>

    @if ($order->status->value === 'pending' && $order->expires_at)
        <div class="mb-6 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-inset ring-amber-600/20">
            Waiting for payment until <strong>{{ $order->expires_at->format('d M Y, h:i A') }}</strong>. After that it expires and its seats and voucher are released
            (unless a payment is waiting for review).
        </div>
    @endif

    {{-- money at a glance --}}
    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 max-sm:[&>div]:gap-3 max-sm:[&>div]:p-3 max-sm:[&>div:first-child]:col-span-2 max-sm:[&>div>span]:size-9 max-sm:[&_p]:whitespace-normal max-sm:[&_p.font-semibold]:text-xl">
        <x-admin.stat-card label="Total" :value="$tk($order->total)" icon="credit-card" :hint="$order->items->count().' '.str('course')->plural($order->items->count())" />
        <x-admin.stat-card label="Paid" :value="$tk($order->paid_amount)" icon="check-circle" :hint="$order->completed_at ? 'Fully paid '.$order->completed_at->format('d M Y') : null" />
        <x-admin.stat-card label="Still due" :value="$tk(in_array($order->status->value, ['expired', 'cancelled']) ? 0 : $order->dueAmount())" icon="clock"
            :hint="in_array($order->status->value, ['expired', 'cancelled']) ? 'Order '.$order->status->value : null" />
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- main: courses + their dues, then payments --}}
        <div class="space-y-6 lg:col-span-2">
            @foreach ($order->items as $item)
                <x-admin.card :title="$item->course?->title ?? 'Course removed'" class="max-sm:[&>header]:flex-wrap max-sm:[&>header>div]:flex-wrap">
                    <x-slot:actions>
                        <x-admin.badge :color="$item->payment_plan->value === 'installment' ? 'blue' : 'gray'">
                            {{ $item->payment_plan->value === 'installment' ? 'Installments' : 'Full payment' }}
                        </x-admin.badge>
                        @if ($item->renews_enrollment_id)
                            <x-admin.badge color="amber">Renewal</x-admin.badge>
                            @if ($item->renewed_until)
                                <x-admin.badge color="green">Access until {{ $item->renewed_until->format('d M Y') }}</x-admin.badge>
                            @endif
                        @elseif ($item->enrollment)
                            <a href="{{ route('admin.enrollments.show', $item->enrollment) }}" title="Open this student's progress, marks and access">
                                <x-admin.badge color="green">Enrolled ›</x-admin.badge>
                            </a>
                        @endif
                    </x-slot:actions>

                    <div class="mb-4 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                        <p class="text-slate-500">Batch: <span class="font-medium text-slate-900">{{ $item->batch?->name ?? '—' }}</span>
                            @if ($item->batch?->start_date) <span class="text-slate-400">· starts {{ $item->batch->start_date->format('d M Y') }}</span> @endif
                        </p>
                        <p class="text-slate-500 sm:text-right">
                            @if ((float) $item->list_price > (float) $item->sale_price)
                                <span class="text-slate-400 line-through">{{ $tk($item->list_price) }}</span>
                            @endif
                            <span class="font-medium text-slate-900">{{ $tk($item->sale_price) }}</span>
                            @if ((float) $item->combo_discount > 0) <span class="text-emerald-700">− {{ $tk($item->combo_discount) }} combo</span> @endif
                            @if ((float) $item->voucher_discount > 0) <span class="text-emerald-700">− {{ $tk($item->voucher_discount) }} voucher</span> @endif
                            = <span class="font-semibold text-slate-900">{{ $tk($item->net_price) }}</span>
                        </p>
                    </div>

                    <div class="overflow-x-auto rounded-lg ring-1 ring-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-sm max-sm:[&_td]:whitespace-nowrap max-sm:[&_td]:px-3 max-sm:[&_th]:whitespace-nowrap max-sm:[&_th]:px-3">
                            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-2 font-semibold">Due</th>
                                    <th class="px-4 py-2 text-right font-semibold">Amount</th>
                                    <th class="px-4 py-2 font-semibold">Status</th>
                                    <th class="px-4 py-2 font-semibold">Paid on</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach ($item->installments as $due)
                                    <tr>
                                        <td class="px-4 py-2 text-slate-900">{{ $due->title }}</td>
                                        <td class="px-4 py-2 text-right font-medium text-slate-900">{{ $tk($due->amount) }}</td>
                                        <td class="px-4 py-2"><x-admin.badge :color="$dueColors[$due->status->value] ?? 'gray'">{{ $dueLabels[$due->status->value] ?? $due->status->value }}</x-admin.badge></td>
                                        <td class="px-4 py-2 text-slate-500">{{ $due->paid_at?->format('d M Y') ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-admin.card>
            @endforeach

            <x-admin.card title="Payments sent for this order" :padded="false">
                @if ($order->payments->isEmpty())
                    <x-admin.empty-state icon="inbox" title="No payment yet" message="Payments the student submits for this order show up here." />
                @else
                    <x-admin.table>
                        <x-slot:head>
                            <th>Submitted</th>
                            <th>Method</th>
                            <th class="text-right">Amount</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </x-slot:head>
                        @foreach ($order->payments as $payment)
                            <tr>
                                <td class="whitespace-nowrap text-slate-500">{{ $payment->created_at->format('d M Y, h:i A') }}</td>
                                <td>{{ $payment->provider ?: strtoupper($payment->method->value) }}</td>
                                <td class="whitespace-nowrap text-right font-medium text-slate-900">{{ $tk($payment->amount) }}</td>
                                <td><x-admin.badge :color="$payColors[$payment->status->value]">{{ ucfirst($payment->status->value) }}</x-admin.badge></td>
                                <td class="text-right">
                                    <x-admin.button :href="route('admin.payments.show', $payment)" variant="secondary" size="sm">
                                        {{ $payment->status->value === 'pending' ? 'Review' : 'View' }}
                                    </x-admin.button>
                                </td>
                            </tr>
                        @endforeach
                    </x-admin.table>
                @endif
            </x-admin.card>

            <x-admin.card title="Invoices" :padded="false">
                @if ($order->invoices->isEmpty())
                    <x-admin.empty-state icon="file" title="No invoice yet" message="An invoice is made for every verified payment (and a BDT 0 one for free courses)." />
                @else
                    <x-admin.table>
                        <x-slot:head>
                            <th>Invoice</th>
                            <th class="text-right">Amount</th>
                            <th>Sent</th>
                            <th class="text-right">Actions</th>
                        </x-slot:head>
                        @foreach ($order->invoices as $invoice)
                            <tr>
                                <td class="whitespace-nowrap">
                                    <div class="font-medium text-slate-900">{{ $invoice->invoice_no }}</div>
                                    <div class="text-xs text-slate-500">{{ $invoice->issued_at->format('d M Y, h:i A') }}</div>
                                </td>
                                <td class="whitespace-nowrap text-right font-medium text-slate-900">{{ $tk($invoice->amount) }}</td>
                                <td class="whitespace-nowrap text-xs text-slate-500">
                                    <div>Email: {{ $invoice->emailed_at?->format('d M, h:i A') ?? 'not sent yet' }}</div>
                                    <div>SMS: {{ $invoice->sms_sent_at?->format('d M, h:i A') ?? 'not sent yet' }}</div>
                                </td>
                                <td><x-admin.invoice-actions :invoice="$invoice" compact class="justify-end" /></td>
                            </tr>
                        @endforeach
                    </x-admin.table>
                @endif
            </x-admin.card>
        </div>

        {{-- side: who and how much --}}
        <div class="space-y-6">
            <x-admin.student-card :student="$order->student" />

            <x-admin.card title="Amounts">
                <x-admin.info-list :items="array_filter([
                    'Subtotal' => $tk($order->subtotal),
                    'Combo discount' => (float) $order->combo_discount > 0 ? '− '.$tk($order->combo_discount) : null,
                    'Voucher discount' => (float) $order->voucher_discount > 0 ? '− '.$tk($order->voucher_discount) : null,
                    'Total' => $tk($order->total),
                    'Paid' => $tk($order->paid_amount),
                ], fn ($v) => $v !== null)" />
            </x-admin.card>

            <x-admin.card title="Details">
                <x-admin.info-list :items="array_filter([
                    'Combo' => $order->combo?->title,
                    'Voucher' => $order->voucher ? $order->voucher->code.($order->voucher->title ? ' ('.$order->voucher->title.')' : '') : null,
                    'Referred by' => $order->attribution?->affiliate?->name,
                    'Pay before' => $order->status->value === 'pending' ? $order->expires_at?->format('d M Y, h:i A') : null,
                    'Fully paid on' => $order->completed_at?->format('d M Y, h:i A'),
                    'Cancelled on' => $order->cancelled_at?->format('d M Y, h:i A'),
                    'Placed' => $order->created_at->format('d M Y, h:i A'),
                ], fn ($v) => $v !== null)" />
            </x-admin.card>

            @if (filled($order->note))
                {{-- an order an admin made: who made it ("Created by admin ...") and their note. Students don't see it. --}}
                <x-admin.card title="Note">
                    <p class="whitespace-pre-line text-sm text-slate-700">{{ $order->note }}</p>
                </x-admin.card>
            @endif
        </div>
    </div>
</x-admin.layout>
