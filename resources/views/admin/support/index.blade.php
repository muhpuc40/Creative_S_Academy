{{-- Support tickets. See Admin\Communication\SupportTicketController. --}}
@php
    use App\Enums\TicketStatus;
    use App\Http\Controllers\Admin\Communication\SupportTicketController;
    $statusColor = ['open' => 'amber', 'answered' => 'green', 'closed' => 'gray'];
@endphp
<x-admin.layout title="Support">
    <x-admin.page-header title="Support"
        description="Tickets from students, affiliates and instructors. Open = waiting for us, Answered = waiting for them." />

    <form method="GET" action="{{ route('admin.support.index') }}" class="mb-6 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-2 sm:grid-cols-2 sm:gap-3 lg:grid-cols-[1fr_11rem_11rem_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by ticket no., subject, name, email or phone..."
               class="col-span-3 block w-full sm:col-span-1 rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600">

        <select name="status" class="block w-full rounded-lg border-0 bg-white px-2 sm:px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600">
            <option value="">All statuses</option>
            @foreach (TicketStatus::cases() as $case)
                <option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>
            @endforeach
        </select>

        <select name="who" class="block w-full rounded-lg border-0 bg-white px-2 sm:px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600">
            <option value="">Everyone</option>
            @foreach (SupportTicketController::WHO as $value => $label)
                <option value="{{ $value }}" @selected($who === $value)>{{ $label }}s</option>
            @endforeach
        </select>

        <div class="flex gap-2">
            <x-admin.button type="submit">Filter</x-admin.button>
            @if ($filtered)
                <x-admin.button :href="route('admin.support.index')" variant="secondary">Reset</x-admin.button>
            @endif
        </div>
    </form>

    <x-admin.card :padded="false">
        @if ($tickets->isEmpty())
            <x-admin.empty-state icon="message"
                :title="$filtered ? 'No ticket matches your filter' : 'No tickets yet'"
                message="Tickets that students, affiliates and instructors open appear here." />
        @else
            <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
                <x-slot:head>
                    <th>Ticket</th>
                    <th>Subject</th>
                    <th>From</th>
                    <th>Status</th>
                    <th>Last reply</th>
                </x-slot:head>
                @foreach ($tickets as $ticket)
                    @php $unread = $ticket->unreadByAdmin(); @endphp
                    <tr class="cursor-pointer hover:bg-slate-50" onclick="if (!event.target.closest('a')) window.location='{{ route('admin.support.show', $ticket) }}'">
                        <td class="whitespace-nowrap">
                            <a href="{{ route('admin.support.show', $ticket) }}" class="font-mono text-xs font-medium text-indigo-600 hover:text-indigo-500">{{ $ticket->ticket_no }}</a>
                            <p class="text-xs text-slate-500">{{ $ticket->created_at->format('d M Y') }}</p>
                        </td>
                        <td class="max-w-xs">
                            <p class="truncate {{ $unread ? 'font-semibold text-slate-900' : 'text-slate-700' }}">
                                @if ($unread)<span class="mr-1.5 inline-block size-2 rounded-full bg-indigo-600 align-middle" title="Not read yet"></span>@endif{{ $ticket->subject }}
                            </p>
                        </td>
                        <td>
                            <p class="text-slate-900">{{ $ticket->user?->name ?? 'Removed account' }}</p>
                            <p class="text-xs text-slate-500">{{ SupportTicketController::WHO[$ticket->user_type] ?? $ticket->user_type }}</p>
                        </td>
                        <td><x-admin.badge :color="$statusColor[$ticket->status->value]">{{ $ticket->status->label() }}</x-admin.badge></td>
                        <td class="whitespace-nowrap text-slate-500">
                            <p>{{ $ticket->last_reply_at->format('d M Y, h:i A') }}</p>
                            <p class="text-xs">by {{ $ticket->last_reply_by === 'admin' ? 'us' : 'them' }}</p>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    @if ($tickets->hasPages())
        <div class="mt-4">{{ $tickets->links() }}</div>
    @endif
</x-admin.layout>
