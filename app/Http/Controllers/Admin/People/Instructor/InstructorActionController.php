<?php

namespace App\Http\Controllers\Admin\People\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Instructor;
use App\Services\People\AccountActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/**
 * The Action tab of an instructor's page: the LOGIN account (suspend so they can't sign in, sign out, reset password).
 * The sign-up decision (approve / reject) is InstructorController's.
 */
class InstructorActionController extends Controller
{
    public function __construct(private AccountActions $actions) {}

    /** PATCH /people/instructors/{instructor}/account/suspend */
    public function suspend(Instructor $instructor): RedirectResponse
    {
        $this->actions->suspend($instructor);

        return back()->with('success', "{$instructor->name}'s account is suspended and signed out everywhere.");
    }

    /** PATCH /people/instructors/{instructor}/account/reactivate */
    public function reactivate(Instructor $instructor): RedirectResponse
    {
        $this->actions->reactivate($instructor);

        return back()->with('success', "{$instructor->name} can sign in again.");
    }

    /** POST /people/instructors/{instructor}/account/logout */
    public function logout(Instructor $instructor): RedirectResponse
    {
        $count = $this->actions->logout($instructor);

        return back()->with('success', "Signed out of {$count} ".str('device')->plural($count).'.');
    }

    /** POST /people/instructors/{instructor}/account/force-logout */
    public function forceLogout(Instructor $instructor): RedirectResponse
    {
        $count = $this->actions->forceLogout($instructor);

        return back()->with('success', "Signed out of {$count} ".str('device')->plural($count).'. The next sign-in needs a code.');
    }

    /** PUT /people/instructors/{instructor}/account/password */
    public function password(Request $request, Instructor $instructor): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'password' => ['required', Password::min(8)->letters()->numbers()],
        ]);

        $this->actions->resetPassword($instructor, $data['password']);

        return back()->with('success', 'Password changed. They are signed out everywhere.');
    }
}
