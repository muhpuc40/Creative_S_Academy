{{-- Sales > Payments > Record payment, before the order is known: the student, then one of their unpaid orders. Needs: $student (or null), $orders (theirs, unpaid). --}}
@php($tk = fn ($amount) => 'Tk '.number_format((float) $amount, (float) $amount == (int) $amount ? 0 : 2))
<x-admin.layout title="Record payment">
    <x-admin.page-header inline title="Record payment"
        description="Money you received for a student's order: cash at the office, or a transfer they couldn't send in. It is approved at once.">
        <x-admin.back-button :fallback="route('admin.payments.index')" />
    </x-admin.page-header>

    @if (! $student)
        <x-admin.card title="Which student?">
            {{-- picking one opens their unpaid orders --}}
            <div x-data @student-picked="if ($event.detail) window.location = @js(route('admin.payments.create')) + '?student=' + encodeURIComponent($event.detail.public_id)">
                <x-admin.student-search name="student" label="Student" hint="Then pick one of their unpaid orders." />
            </div>
        </x-admin.card>
    @else
        <x-admin.card title="Which order?" :padded="false">
            <x-slot:actions>
                <x-admin.button :href="route('admin.payments.create')" variant="secondary" size="sm">Change student</x-admin.button>
            </x-slot:actions>

            <div class="border-b border-slate-100 px-5 py-3 text-sm">
                <span class="font-medium text-slate-900">{{ $student->name }}</span>
                <span class="text-slate-500">· {{ collect([$student->email, $student->phone])->filter()->join(' · ') }}</span>
            </div>

            @if ($orders->isEmpty())
                <x-admin.empty-state icon="inbox" title="Nothing to pay" :message="$student->name.' has no order waiting for payment.'" />
            @else
                <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                    <x-slot:head>
                        <th>Order</th>
                        <th>Courses</th>
                        <th class="text-right">Still due</th>
                        <th></th>
                    </x-slot:head>
                    @foreach ($orders as $unpaid)
                        <tr>
                            <td class="whitespace-nowrap">
                                <p class="font-medium text-slate-900">{{ $unpaid->order_no }}</p>
                                <x-admin.order-status :status="$unpaid->status" class="mt-1" />
                            </td>
                            <td class="max-sm:min-w-48 max-sm:whitespace-normal!">{{ $unpaid->items->map(fn ($item) => $item->course?->title ?? 'Course removed')->join(', ') }}</td>
                            <td class="whitespace-nowrap text-right font-medium text-slate-900">{{ $tk($unpaid->dueAmount()) }}</td>
                            <td class="text-right">
                                <x-admin.button :href="route('admin.payments.create', ['order' => $unpaid->order_no])" size="sm">Record payment</x-admin.button>
                            </td>
                        </tr>
                    @endforeach
                </x-admin.table>
            @endif
        </x-admin.card>
    @endif
</x-admin.layout>
