<x-admin.layout title="Add student">
    <x-admin.page-header inline title="Add student" description="The student can sign in at once with this email or phone and password.">
        <x-admin.button :href="route('admin.students.index')" variant="secondary">
            <x-admin.icon name="arrow-left" class="size-4" /> Back
        </x-admin.button>
    </x-admin.page-header>

    <x-admin.card>
        <form method="POST" action="{{ route('admin.students.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="grid grid-cols-1 gap-6 md:grid-cols-[16rem_1fr]">
                @include('admin.people.partials.avatar-field', ['name' => old('name'), 'url' => null])

                <div class="min-w-0 space-y-4">
                    @include('admin.people.students.partials.fields', ['student' => null])

                    <div class="grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                        <x-admin.input name="password" label="Password" type="password" autocomplete="new-password" required
                            hint="At least 8 characters, with letters and numbers." />
                        <x-admin.input name="password_confirmation" label="Repeat password" type="password" autocomplete="new-password" required />
                    </div>

                    <div class="flex justify-end gap-2">
                        <x-admin.button :href="route('admin.students.index')" variant="secondary">Cancel</x-admin.button>
                        <x-admin.button type="submit"><x-admin.icon name="plus" class="size-4" /> Add student</x-admin.button>
                    </div>
                </div>
            </div>
        </form>
    </x-admin.card>
</x-admin.layout>
