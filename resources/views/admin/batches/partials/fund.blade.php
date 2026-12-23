{{--
Instructor fund tab. Every verified payment of this batch adds the instructors' % to the fund. The admin
shares the ready money among the instructors (Settle) any time, as often as they like; the suggestion
splits it by classes taught (recorded classes already available + live classes held).
--}}
@php
    $tk = fn($value) => 'Tk ' . number_format((float) $value, fmod((float) $value, 1) ? 2 : 0);

    // the Settle popup's rows: everyone who taught here (not deleted), with the suggested amount (or what was typed before an error)
    $typed = old('shares');
    $rows = $fundTeachers->reject(fn($row) => $row['instructor']->trashed())->map(fn($row, $id) => [
        'id' => $id,
        'name' => $row['instructor']->name,
        'recorded' => $row['recorded'],
        'live' => $row['live'],
        'suggested' => $fundSuggestion[$id] ?? 0,
        'amount' => is_array($typed) ? (string) ($typed[$id] ?? '') : (string) ($fundSuggestion[$id] ?? 0),
    ])->values();
@endphp

<div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4 max-sm:[&>div]:gap-2.5 max-sm:[&>div]:p-3 max-sm:[&>div>span]:size-9 max-sm:[&_p]:whitespace-normal max-sm:[&_p.font-semibold]:text-lg max-sm:[&_p.font-semibold]:wrap-anywhere">
    <x-admin.stat-card compact label="Received" :value="$tk($fund['received'])" icon="wallet" :hint="$fund['payments'] . ' ' . str('payment')->plural($fund['payments'])" />
    <x-admin.stat-card compact label="On hold" :value="$tk($fund['on_hold'])" icon="clock" hint="Not ready yet" />
    <x-admin.stat-card compact label="Ready to share" :value="$tk($fund['ready'])" icon="check-circle"
        hint="Need Settlement" />
    <x-admin.stat-card compact label="Shared" :value="$tk($fund['settled'])" icon="send" hint="Given to instructors" />
</div>

<div x-data="{
        open: @js($errors->hasAny(['shares', 'shares.*', 'note'])),
        ready: {{ $fund['ready'] }},
        rows: @js($rows),
        get total() { return Math.round(this.rows.reduce((sum, r) => sum + (parseFloat(r.amount) || 0), 0) * 100) / 100 },
        get over() { return this.total > this.ready + 0.001 },
        money(v) { return 'Tk ' + v.toLocaleString('en-US', { maximumFractionDigits: 2 }) },
        suggest() { this.rows.forEach(r => r.amount = String(r.suggested)) },
     }">

    <x-admin.card title="Settlements" :padded="false" class="mb-6">
        <x-slot:actions>
            <x-admin.button size="sm" @click="open = true" :disabled="$fund['ready'] <= 0 || $rows->isEmpty()"
                :title="$rows->isEmpty() ? 'No classes taught yet' : null">
                <x-admin.icon name="send" class="size-4" /> Settle
            </x-admin.button>
        </x-slot:actions>

        @if ($settlements->isEmpty())
            <x-admin.empty-state icon="send" title="Nothing shared yet" message="Each time you settle, it shows up here." />
        @else
            <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                <x-slot:head>
                    <th>Date</th>
                    <th>Instructors</th>
                    <th>Note</th>
                    <th class="text-right!">Total</th>
                    <th>By</th>
                </x-slot:head>
                @foreach ($settlements as $settlement)
                    <tr class="align-top">
                        <td class="whitespace-nowrap text-slate-500">{{ $settlement->created_at->format('d M Y, h:i A') }}</td>
                        <td>
                            <ul class="space-y-1">
                                @foreach ($settlement->earnings as $earning)
                                    <li class="flex flex-wrap items-baseline gap-x-2">
                                        <span
                                            class="font-medium text-slate-900">{{ $earning->instructor?->name ?? 'Deleted instructor' }}</span>
                                        <span class="text-slate-700">{{ $tk($earning->amount) }}</span>
                                        <span class="text-xs text-slate-400">{{ $earning->recorded_count }} rec ·
                                            {{ $earning->live_count }} live</span>
                                    </li>
                                @endforeach
                            </ul>
                        </td>
                        <td>@if ($settlement->note)
                        <p class="mt-1 text-xs text-slate-500 max-sm:w-56 max-sm:whitespace-normal">{{ $settlement->note }}</p> @endif
                        </td>
                        <td class="whitespace-nowrap text-right font-medium text-slate-900">{{ $tk($settlement->total_amount) }}
                        </td>
                        <td class="whitespace-nowrap text-slate-500">{{ $settlement->settledBy?->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    <x-admin.dialog show="open" close="open = false" title="'Settle the instructor fund'" max-width="max-w-2xl">
        <form method="POST" action="{{ route('admin.batch-settlements.store', $batch) }}" class="space-y-4">
            @csrf
            <p class="text-slate-500">
                Ready to share: <span class="font-semibold text-slate-900" x-text="money(ready)"></span>.
                Amounts are suggested by classes taught (recorded classes available + live classes held); change them
                as you like. Each part goes to the instructor's balance at once.
            </p>

            @if ($errors->hasAny(['shares', 'shares.*']))
                <x-admin.alert type="error">{{ $errors->first('shares') ?: $errors->first('shares.*') }}</x-admin.alert>
            @endif

            <div class="overflow-hidden rounded-lg ring-1 ring-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5 text-left">Instructor</th>
                            <th class="w-36 px-4 py-2.5 text-right sm:w-44">Amount (Tk)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="row in rows" :key="row.id">
                            <tr>
                                <td class="px-4 py-2">
                                    <p class="font-medium text-slate-900" x-text="row.name"></p>
                                    <p class="text-xs text-slate-500"
                                        x-text="row.recorded + ' recorded · ' + row.live + ' live'"></p>
                                </td>
                                <td class="px-4 py-2">
                                    <input type="number" step="0.01" min="0" :name="'shares[' + row.id + ']'"
                                        x-model="row.amount" :aria-label="'Amount for ' + row.name"
                                        class="block w-full rounded-lg border-0 px-3 py-1.5 text-right text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 focus:outline-none">
                                </td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot class="bg-slate-50">
                        <tr>
                            <td class="px-4 py-2.5 font-semibold text-slate-900">Total</td>
                            <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold"
                                :class="over ? 'text-red-600' : 'text-slate-900'" x-text="money(total)"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p x-show="over" x-cloak class="text-xs text-red-600">The total is more than the ready money.</p>

            <x-admin.input id="fund_note" name="note" label="Note" maxlength="255" required
                placeholder="e.g. December share" />

            <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-4">
                <button type="button" @click="suggest()"
                    class="text-sm font-medium text-indigo-600 hover:text-indigo-500">Use the suggestion</button>
                <div class="flex gap-2">
                    <x-admin.button variant="secondary" @click="open = false">Cancel</x-admin.button>
                    <x-admin.button type="submit" x-bind:disabled="over || total <= 0">Settle</x-admin.button>
                </div>
            </div>
        </form>
    </x-admin.dialog>
</div>

<x-admin.card title="Payments into the fund" :padded="false">
    @if ($fundEntries->isEmpty())
        <x-admin.empty-state icon="wallet" title="No payments yet"
            message="Each verified payment of this batch adds the instructors' share here." />
    @else
    <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
        <x-slot:head>
            <th>Paid on</th>
            <th>Order</th>
            <th>Student</th>
            <th class="text-right!">Payment</th>
            <th class="text-right!">To fund</th>
            <th>Status</th>
        </x-slot:head>
        @foreach ($fundEntries as $entry)
        @php($order = $entry->orderItem?->order)
        <tr>
            <td class="whitespace-nowrap text-slate-500">{{ $entry->created_at->format('d M Y') }}</td>
            <td class="whitespace-nowrap">
                @if ($order)
                    <a href="{{ route('admin.orders.show', $order) }}"
                        class="font-medium text-indigo-600 hover:text-indigo-500">{{ $order->order_no }}</a>
                @else
                    <span class="text-slate-400">—</span>
                @endif
            </td>
            <td>
                @if ($order?->student)
                    <a href="{{ route('admin.students.show', $order->student) }}"
                        class="font-medium text-slate-900 hover:text-indigo-600">{{ $order->student->name }}</a>
                @else
                    <span class="text-slate-400">Deleted account</span>
                @endif
            </td>
            <td class="whitespace-nowrap text-right text-slate-500">
                {{ $tk($entry->base_amount) }}
                <p class="text-xs text-slate-400">{{ $entry->installment?->title }}</p>
            </td>
            <td class="whitespace-nowrap text-right">
                <span class="font-medium text-slate-900">{{ $tk($entry->amount) }}</span>
                <p class="text-xs text-slate-400">
                    {{ rtrim(rtrim(number_format((float) $entry->rate_percent, 2), '0'), '.') }}%
                </p>
            </td>
            <td class="whitespace-nowrap">
                @if ($entry->available_at->isFuture())
                    <x-admin.badge color="blue">On hold</x-admin.badge>
                    <p class="mt-0.5 text-xs text-slate-400">Until {{ $entry->available_at->format('d M Y') }}</p>
                @else
                    <x-admin.badge color="green">In fund</x-admin.badge>
                @endif
            </td>
        </tr>
        @endforeach
    </x-admin.table>
    @if ($fundEntries->hasPages())
        <div class="border-t border-slate-100 px-5 py-3">{{ $fundEntries->links() }}</div>
    @endif
    @endif
</x-admin.card>