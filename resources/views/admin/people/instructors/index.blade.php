<x-admin.layout title="Instructors">
    <x-admin.page-header title="Instructors"
        :description="$pendingCount ? $pendingCount.' '.Str::plural('sign-up', $pendingCount).' waiting for your decision.' : 'Everyone who teaches: sign-ups and instructors you added.'">
        <x-admin.button :href="route('admin.instructors.create')"><x-admin.icon name="plus" class="size-4" /> Add instructor</x-admin.button>
    </x-admin.page-header>

    <form method="GET" action="{{ route('admin.instructors.index') }}" class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by name, email or phone..."
               class="block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600">

        <select name="status" class="block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600">
            <option value="">Any status</option>
            <option value="pending" @selected($filter === 'pending')>Pending</option>
            <option value="approved" @selected($filter === 'approved')>Approved</option>
            <option value="rejected" @selected($filter === 'rejected')>Rejected</option>
            <option value="suspended" @selected($filter === 'suspended')>Suspended</option>
        </select>

        <div class="flex gap-2">
            <x-admin.button type="submit">Filter</x-admin.button>
            @if (request()->hasAny(['q', 'status']))
                <x-admin.button :href="route('admin.instructors.index')" variant="secondary">Reset</x-admin.button>
            @endif
        </div>
    </form>

    <x-admin.card :padded="false">
        @if ($instructors->isEmpty())
            <x-admin.empty-state icon="user"
                :title="request()->hasAny(['q', 'status']) ? 'No instructor matches your filter' : 'No instructors yet'"
                message="They show up here after they sign up in the instructor panel." />
        @else
            <x-admin.table>
                <x-slot:head>
                    <th>Instructor</th>
                    <th>Phone</th>
                    <th>Status</th>
                    <th>Registered</th>
                    <th>Decided</th>
                    <th class="text-right">Actions</th>
                </x-slot:head>
                @foreach ($instructors as $instructor)
                    @php
                        $state = $instructor->status === \App\Enums\UserStatus::Suspended ? 'suspended' : $instructor->approval_status->value;
                        $color = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'suspended' => 'gray'][$state];
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('admin.instructors.show', $instructor) }}" class="font-medium text-slate-900 hover:text-indigo-600">{{ $instructor->name }}</a>
                            <p class="text-xs text-slate-500">{{ $instructor->email }}</p>
                        </td>
                        <td class="text-slate-500">{{ $instructor->phone ?? '—' }}</td>
                        <td>
                            <x-admin.badge :color="$color">{{ ucfirst($state) }}</x-admin.badge>
                            @unless ($instructor->isProfileComplete())
                                <div class="mt-1"><x-admin.badge color="amber">Incomplete profile</x-admin.badge></div>
                            @endunless
                        </td>
                        <td class="text-slate-500">{{ $instructor->created_at->format('d M Y') }}</td>
                        <td class="text-slate-500">
                            @if ($instructor->approved_at)
                                {{ $instructor->approved_at->format('d M Y') }}
                                @if ($instructor->approvedBy)
                                    <span class="block text-xs text-slate-400">by {{ $instructor->approvedBy->name }}</span>
                                @endif
                            @else
                                &mdash;
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('admin.instructors.show', $instructor) }}" class="inline-block rounded-lg p-1.5 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600"
                               title="View details" aria-label="View details">
                                <x-admin.icon name="eye" class="size-4" />
                            </a>
                            @if ($state === 'pending')
                                <form method="POST" action="{{ route('admin.instructors.approve', $instructor) }}" class="inline"
                                      onsubmit="return confirm('Approve this instructor? They get a welcome email.')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-lg p-1.5 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600"
                                            title="Approve" aria-label="Approve">
                                        <x-admin.icon name="check" class="size-4" />
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.instructors.reject', $instructor) }}" class="inline"
                                      onsubmit="return confirm('Reject this instructor?')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                            title="Reject" aria-label="Reject">
                                        <x-admin.icon name="x-circle" class="size-4" />
                                    </button>
                                </form>
                            @elseif ($state === 'approved')
                                <form method="POST" action="{{ route('admin.instructors.suspend', $instructor) }}" class="inline"
                                      onsubmit="return confirm('Suspend this instructor? They are signed out everywhere and can\'t log in.')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
                                            title="Suspend" aria-label="Suspend">
                                        <x-admin.icon name="shield" class="size-4" />
                                    </button>
                                </form>
                            @elseif ($state === 'suspended')
                                <form method="POST" action="{{ route('admin.instructors.reactivate', $instructor) }}" class="inline"
                                      onsubmit="return confirm('Reactivate this instructor?')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-lg p-1.5 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600"
                                            title="Reactivate" aria-label="Reactivate">
                                        <x-admin.icon name="check-circle" class="size-4" />
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    @if ($instructors->hasPages())
        <div class="mt-4">{{ $instructors->links() }}</div>
    @endif
</x-admin.layout>
