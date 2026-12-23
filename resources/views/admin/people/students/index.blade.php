<x-admin.layout title="Students">
    <x-admin.page-header inline title="Students" description="Everyone with a student account. Open one to edit the profile or manage the account.">
        <x-admin.button :href="route('admin.students.create')">
            <x-admin.icon name="plus" class="size-4" /> Add student
        </x-admin.button>
    </x-admin.page-header>

    <form method="GET" action="{{ route('admin.students.index') }}" class="mb-6 grid grid-cols-[minmax(0,1fr)_auto] gap-2 sm:grid-cols-2 sm:gap-3 lg:grid-cols-[1fr_12rem_auto]">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search by name, email, phone or roll..."
            class="col-span-2 block w-full sm:col-span-1 rounded-lg border-0 bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600">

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
            <x-admin.table class="max-sm:[&_td]:whitespace-nowrap">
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
                            <a href="{{ route('admin.students.show', $student) }}" class="font-medium text-slate-900">{{ $student->name }}</a>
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
