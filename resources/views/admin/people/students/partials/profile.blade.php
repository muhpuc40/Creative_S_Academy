<x-admin.card>
    <form method="POST" action="{{ route('admin.students.update', $student) }}" enctype="multipart/form-data">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 gap-6 md:grid-cols-[16rem_1fr]">
            @include('admin.people.partials.avatar-field', ['name' => $student->name, 'url' => $student->avatarUrl()])

            <div class="min-w-0 space-y-4">
                @include('admin.people.students.partials.fields', ['student' => $student])

                <div class="flex justify-end">
                    <x-admin.button type="submit">Save profile</x-admin.button>
                </div>
            </div>
        </div>
    </form>
</x-admin.card>
