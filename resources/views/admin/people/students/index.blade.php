<x-admin.layout title="Students">
    <x-admin.page-header title="Students" description="Everyone with a student account. Open one to edit the profile or manage the account.">
        <x-admin.button :href="route('admin.students.create')">
            <x-admin.icon name="plus" class="size-4" /> Add student
        </x-admin.button>
    </x-admin.page-header>

    <form method="GET" action="{{ route('admin.students.index') }}" class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by name, email, phone or roll..."
            class="block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600">

        <select name="status" class="block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-600">
            <option value="" @selected(! $status)>All</option>
            <option value="active" @selected($status === 'active')>Active</option>
            <option value="suspended" @selected($status === 'suspended')>Suspended</option>
        </select>

        <div class="flex gap-2">
            <x-admin.button type="submit">Filter</x-admin.button>
            @if (request()->filled('q') || $status)
                <x-admin.button :href="route('admin.students.index')" variant="secondary">Reset</x-admin.button>
            @endif
        </div>
    </form>

    <x-admin.card :padded="false">
        @if ($students->isEmpty())
            <x-admin.empty-state icon="users" title="No students found" message="Students appear here when they sign up, or when you add one." />
        @else
            <x-admin.table>
                <x-slot:head>
                    <th>Student</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Roll</th>
                    <th>Status</th>
                    <th>Joined</th>
                </x-slot:head>
                @foreach ($students as $student)
                    <tr class="cursor-pointer hover:bg-slate-50" onclick="window.location='{{ route('admin.students.show', $student) }}'">
                        <td>
                            <a href="{{ route('admin.students.show', $student) }}" class="flex items-center gap-3">
                                @if ($student->avatarUrl())
                                    <img src="{{ $student->avatarUrl() }}" alt="" class="size-9 shrink-0 rounded-full object-cover">
                                @else
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-sm font-semibold uppercase text-indigo-600">{{ mb_substr($student->name, 0, 1) }}</span>
                                @endif
                                <span class="font-medium text-slate-900">{{ $student->name }}</span>
                            </a>
                        </td>
                        <td class="text-slate-600">{{ $student->email }}</td>
                        <td class="whitespace-nowrap text-slate-600">{{ $student->phone ?? '—' }}</td>
                        <td class="whitespace-nowrap text-slate-600">{{ $student->roll ?? '—' }}</td>
                        <td>
                            @if ($student->isActive())
                                <x-admin.badge color="green">Active</x-admin.badge>
                            @else
                                <x-admin.badge color="red">Suspended</x-admin.badge>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-slate-500">{{ $student->created_at->format('d M Y') }}</td>
                    </tr>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    @if ($students->hasPages())
        <div class="mt-4">{{ $students->links() }}</div>
    @endif
</x-admin.layout>
