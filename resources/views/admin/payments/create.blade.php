{{-- Sales > Payments > Record payment for one order. Needs: $order, $courses (per course, its open dues), $accounts (all, active first). --}}
@php
    $tk = fn ($amount) => 'Tk '.number_format((float) $amount, (float) $amount == (int) $amount ? 0 : 2);
    $config = [
        'courses' => $courses,
        'accounts' => $accounts->map(fn ($account) => ['id' => $account->id, 'method' => $account->method->value]),
        // after a refused save, start where the admin left off
        'old' => ['dues' => array_map('intval', (array) old('installment_ids', [])), 'account' => (string) old('payment_account_id', '')],
    ];
@endphp
<x-admin.layout title="Record payment">
    <x-admin.page-header inline title="Record payment"
        description="Money you received for this order: cash at the office, or a transfer the student couldn't send in. It is approved at once.">
        <x-admin.back-button :fallback="route('admin.orders.show', $order)" />
    </x-admin.page-header>

    @if (! $order->isPayable())
        <x-admin.card class="max-w-3xl">
            <x-admin.empty-state icon="inbox" :title="'Order '.$order->order_no.' has nothing to pay'"
                message="Only an order waiting for payment, or partly paid, can take a payment. For an expired order, make a new one.">
                <div class="flex flex-wrap justify-center gap-2">
                    <x-admin.button :href="route('admin.orders.show', $order)" variant="secondary">Open the order</x-admin.button>
                    <x-admin.button :href="route('admin.payments.create')">Pick another order</x-admin.button>
                </div>
            </x-admin.empty-state>
        </x-admin.card>
    @else
        <form method="POST" action="{{ route('admin.payments.store') }}" x-data="recordPayment(@js($config))" @submit="submitting = true"
            class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
            @csrf
            <input type="hidden" name="order_id" value="{{ $order->id }}">

            <div class="space-y-6 lg:col-span-2">
                {{-- the dues, ticked as on the student's own payment form --}}
                <x-admin.card title="What is being paid">
                    @foreach (['order_id', 'installment_ids', 'amount'] as $key)
                        @error($key)
                            <p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-inset ring-red-600/20">{{ $message }}</p>
                        @enderror
                    @endforeach

                    <div class="space-y-3">
                        <template x-for="(course, c) in courses" :key="c">
                            <div class="rounded-lg p-3 ring-1 ring-inset ring-slate-200">
                                <p class="text-sm font-medium text-slate-900" x-text="course.title"></p>
                                <p x-show="course.batch" class="text-xs text-slate-500" x-text="course.batch"></p>
                                <ul class="mt-2 space-y-1">
                                    <template x-for="(due, i) in course.dues" :key="due.id">
                                        <li>
                                            <label class="flex items-center gap-3 rounded-md px-2 py-1.5 text-sm"
                                                :class="open(course.dues, i) ? 'cursor-pointer text-slate-700 hover:bg-slate-50' : 'text-slate-400'">
                                                <input type="checkbox" class="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-600"
                                                    :checked="selected.includes(due.id)" :disabled="!open(course.dues, i)" @change="toggle(course.dues, i)">
                                                <span class="flex-1">
                                                    <span x-text="due.title"></span>
                                                    <a x-show="due.review_url" :href="due.review_url" class="ml-2 text-xs font-medium text-blue-700 hover:underline">being verified: review it first</a>
                                                    <span x-show="!due.review_url && !open(course.dues, i)" class="ml-2 text-xs">after the one being verified</span>
                                                </span>
                                                <span class="font-medium text-slate-900" x-text="tk(due.amount)"></span>
                                            </label>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </template>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">A course's dues are paid in order: ticking one ticks the ones before it.</p>
                </x-admin.card>

                <x-admin.card title="How it was paid">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <x-admin.select name="payment_account_id" label="Paid into" x-model="accountId" required>
                                <option value="">Choose our account...</option>
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->id }}">{{ $account->label() }}{{ $account->is_active ? '' : ' (hidden from students)' }}</option>
                                @endforeach
                            </x-admin.select>
                        </div>
                        <div>
                            <label for="trx_id" class="mb-1.5 block text-sm font-medium text-slate-700" x-text="trxLabel"></label>
                            <x-admin.input name="trx_id" required maxlength="60" />
                        </div>
                        <div x-show="method !== 'cash'">
                            <label for="sender_account" class="mb-1.5 block text-sm font-medium text-slate-700"
                                x-text="method === 'bank' ? 'Sender\'s account (optional)' : 'Sender\'s number (optional)'"></label>
                            <x-admin.input name="sender_account" maxlength="60" />
                        </div>
                        <x-admin.input name="paid_at" type="datetime-local" label="Paid at" :value="now()->format('Y-m-d\TH:i')" :max="now()->format('Y-m-d\TH:i')" />
                        <div class="sm:col-span-2">
                            <x-admin.textarea name="note" label="Note (optional)" rows="2" placeholder="Paid at the Agrabad office" />
                        </div>
                    </div>
                </x-admin.card>
            </div>

            <div class="space-y-6 lg:sticky lg:top-24">
                <x-admin.student-card :student="$order->student" />

                <x-admin.card :title="'Order '.$order->order_no">
                    <x-slot:actions>
                        <x-admin.button :href="route('admin.orders.show', $order)" variant="secondary" size="sm">Open</x-admin.button>
                    </x-slot:actions>
                    <x-admin.info-list :items="['Total' => $tk($order->total), 'Paid so far' => $tk($order->paid_amount), 'Still due' => $tk($order->dueAmount())]" />

                    <div class="mt-3 border-t border-slate-100 pt-4">
                        <p class="flex items-baseline justify-between">
                            <span class="text-sm text-slate-500">This payment</span>
                            <span class="text-xl font-semibold text-slate-900" x-text="tk(amount)"></span>
                        </p>
                        <x-admin.button type="submit" class="mt-4 w-full" ::disabled="!selected.length || submitting">
                            <span x-text="submitting ? 'Saving...' : 'Record and approve'"></span>
                        </x-admin.button>
                        <p class="mt-2 text-xs text-slate-500">Approved at once: the dues are marked paid, the course opens (or its next part unlocks), and the student gets the invoice by email and SMS.</p>
                    </div>
                </x-admin.card>
            </div>

            {{-- what is sent: the ticked dues and their total --}}
            <template x-for="id in selected" :key="id">
                <input type="hidden" name="installment_ids[]" :value="id">
            </template>
            <input type="hidden" name="amount" :value="amount.toFixed(2)">
        </form>

        @push('scripts')
            <script>
                document.addEventListener('alpine:init', () => {
                    Alpine.data('recordPayment', (config) => ({
                        courses: config.courses,       // [{ title, batch, dues: [{ id, title, amount, status, review_url }] }] - open dues, in order
                        accounts: config.accounts,     // [{ id, method }]
                        selected: config.old.dues,     // the dues ticked (ids)
                        accountId: config.old.account,
                        submitting: false,

                        init() {
                            // each course's next due, unless one is being verified (as on the student's own form)
                            if (!this.selected.length) this.selected = this.courses.flatMap((c) => c.dues[0].status === 'unpaid' ? [c.dues[0].id] : []);
                        },
                        // can be ticked: unpaid, and no earlier due of the course is being verified
                        open(dues, i) {
                            return dues[i].status === 'unpaid' && !dues.slice(0, i).some((d) => d.status === 'pending');
                        },
                        // tick: the ones before it too; untick: the ones after it too
                        toggle(dues, i) {
                            const ids = dues.map((d) => d.id);
                            this.selected = this.selected.includes(ids[i])
                                ? this.selected.filter((id) => !ids.slice(i).includes(id))
                                : [...new Set([...this.selected, ...ids.slice(0, i + 1)])];
                        },
                        get amount() {
                            const cents = this.courses.flatMap((c) => c.dues).filter((d) => this.selected.includes(d.id))
                                .reduce((sum, d) => sum + Math.round(d.amount * 100), 0);
                            return cents / 100;
                        },
                        get method() {
                            return this.accounts.find((a) => String(a.id) === this.accountId)?.method ?? null;
                        },
                        get trxLabel() {
                            return { mfs: 'Transaction ID (TrxID)', bank: 'Bank reference number', cash: 'Receipt number' }[this.method] ?? 'TrxID or receipt number';
                        },
                        tk(amount) {
                            return 'Tk ' + Number(amount).toLocaleString('en-US', { maximumFractionDigits: 2 });
                        },
                    }));
                });
            </script>
        @endpush
    @endif
</x-admin.layout>
