{{-- Sales > Payouts: payout requests of affiliates and instructors together. --}}
@php
    $colors = ['requested' => 'amber', 'paid' => 'green', 'rejected' => 'red', 'cancelled' => 'gray'];
    $select = 'block w-full rounded-lg border-0 bg-white px-2 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600 sm:px-3';
@endphp
<x-admin.layout title="Payouts">
    <x-admin.page-header title="Payouts" description="Affiliates and instructors who asked for their money wait here. Send it by hand, then mark the request as paid." />

    <form method="GET" action="{{ route('admin.payout-requests.index') }}" class="mb-6 grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-[1fr_11rem_11rem_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by name, email, mobile or TrxID..."
               class="col-span-2 block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600 lg:col-span-1">
        <select name="type" aria-label="Who" class="{{ $select }}">
            <option value="">Everyone</option>
            <option value="affiliate" @selected($type === 'affiliate')>Affiliates</option>
            <option value="instructor" @selected($type === 'instructor')>Instructors</option>
        </select>
        <select name="status" aria-label="Status" class="{{ $select }}">
            @foreach (\App\Enums\PayoutStatus::cases() as $case)
                <option value="{{ $case->value }}" @selected($status === $case->value)>{{ $case->label() }}</option>
            @endforeach
            <option value="" @selected($status === '')>Any status</option>
        </select>
        <div class="col-span-2 flex gap-2 lg:col-span-1">
            <x-admin.button type="submit">Filter</x-admin.button>
            @if (request('q') || $type || $status !== 'requested')
                <x-admin.button :href="route('admin.payout-requests.index')" variant="secondary">Reset</x-admin.button>
            @endif
        </div>
    </form>

    <x-admin.card :padded="false">
        @if ($payouts->isEmpty())
            <x-admin.empty-state icon="send" :title="$status === 'requested' && ! $type && ! request('q') ? 'No payout is waiting' : 'No payouts match'"
                message="A request shows up here when an affiliate or instructor asks for their money." />
        @else
            <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                <x-slot:head>
                    <th>Name</th>
                    <th>Type</th>
                    <th class="text-right!">Amount</th>
                    <th>Send to</th>
                    <th>Status</th>
                    <th>Requested</th>
                    <th class="text-right!">Actions</th>
                </x-slot:head>
                @foreach ($payouts as $payout)
                    <tr>
                        <td>
                            <p class="font-medium text-slate-900">{{ $payout->name }}</p>
                            <p class="text-xs text-slate-500">{{ $payout->phone ?? $payout->email }}</p>
                        </td>
                        <td><x-admin.badge :color="$payout->type === 'affiliate' ? 'blue' : 'indigo'">{{ ucfirst($payout->type) }}</x-admin.badge></td>
                        <td class="whitespace-nowrap text-right font-medium text-slate-900">Tk {{ number_format((float) $payout->amount, 2) }}</td>
                        <td>
                            @if ($payout->account)
                                <p class="text-slate-900">{{ $payout->account }}</p>
                                <p class="text-xs text-slate-500">{{ $payout->provider }}</p>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td>
                            <x-admin.badge :color="$colors[$payout->status]">{{ ucfirst($payout->status) }}</x-admin.badge>
                            @if ($payout->trx_id) <p class="mt-1 text-xs text-slate-500">{{ $payout->trx_id }}</p> @endif
                        </td>
                        <td class="whitespace-nowrap text-slate-500">{{ \Illuminate\Support\Carbon::parse($payout->requested_at)->format('d M Y, h:i A') }}</td>
                        <td class="whitespace-nowrap text-right">
                            <x-admin.button :href="route('admin.payout-requests.show', [$payout->type, $payout->id])" variant="secondary">View</x-admin.button>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    @if ($payouts->hasPages())
        <div class="mt-4">{{ $payouts->links() }}</div>
    @endif
</x-admin.layout>
