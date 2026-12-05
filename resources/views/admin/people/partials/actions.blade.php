{{--
    The Action tab, the same for every kind of account.
    @include('admin.people.partials.actions', ['user' => $student, 'routes' => 'admin.students', 'devices' => $devices])
    $routes: route name prefix with .suspend .reactivate .logout .force-logout .password
--}}
<div class="grid gap-6 lg:grid-cols-2">
    <x-admin.card title="Account status">
        @if ($user->isActive())
            <p class="text-sm text-slate-600">A suspended account can't sign in and is signed out everywhere.</p>
            <form method="POST" action="{{ route($routes.'.suspend', $user) }}" class="mt-4"
                onsubmit="return confirm('Suspend {{ addslashes($user->name) }}? They will be signed out everywhere and can\'t sign in.')">
                @csrf @method('PATCH')
                <x-admin.button type="submit" variant="danger"><x-admin.icon name="lock" class="size-4" /> Suspend</x-admin.button>
            </form>
        @else
            <p class="text-sm text-slate-600">This account is suspended and can't sign in.</p>
            <form method="POST" action="{{ route($routes.'.reactivate', $user) }}" class="mt-4"
                onsubmit="return confirm('Reactivate {{ addslashes($user->name) }}? They can sign in again.')">
                @csrf @method('PATCH')
                <x-admin.button type="submit"><x-admin.icon name="check-circle" class="size-4" /> Reactivate</x-admin.button>
            </form>
        @endif
    </x-admin.card>

    <x-admin.card title="Sign out">
        <p class="text-sm text-slate-600">
            Signed in on <span class="font-medium text-slate-900">{{ $devices }} {{ str('device')->plural($devices) }}</span>.
        </p>
        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route($routes.'.logout', $user) }}"
                onsubmit="return confirm('Sign {{ addslashes($user->name) }} out of every device?')">
                @csrf
                <x-admin.button type="submit" variant="secondary"><x-admin.icon name="log-out" class="size-4" /> Logout</x-admin.button>
            </form>
            <form method="POST" action="{{ route($routes.'.force-logout', $user) }}"
                onsubmit="return confirm('Force logout {{ addslashes($user->name) }}? Every device is signed out and forgotten; the next sign-in needs a code.')">
                @csrf
                <x-admin.button type="submit" variant="danger"><x-admin.icon name="log-out" class="size-4" /> Force logout</x-admin.button>
            </form>
        </div>
    </x-admin.card>

    <x-admin.card title="Reset password" class="lg:col-span-2">
        <form method="POST" action="{{ route($routes.'.password', $user) }}" class="grid max-w-3xl gap-4 sm:grid-cols-[1fr_1fr_auto]"
            onsubmit="return confirm('Change the password of {{ addslashes($user->name) }}? They will be signed out everywhere.')">
            @csrf @method('PUT')
            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">New password</label>
                <input id="password" name="password" type="password" autocomplete="new-password" required
                    class="block w-full rounded-lg border-0 px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-600">
                @error('password', 'password') <p class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-slate-700">Repeat it</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required
                    class="block w-full rounded-lg border-0 px-3 py-2 text-sm text-slate-900 shadow-sm ring-1 ring-inset ring-slate-300 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-600">
            </div>
            <div>
                <span class="mb-1.5 hidden text-sm sm:block">&nbsp;</span>
                <x-admin.button type="submit"><x-admin.icon name="shield" class="size-4" /> Change password</x-admin.button>
            </div>
            <p class="text-xs text-slate-500 sm:col-span-3">At least 8 characters, with letters and numbers. They are signed out everywhere.</p>
        </form>
    </x-admin.card>
</div>
