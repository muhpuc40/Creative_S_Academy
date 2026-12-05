<?php

namespace App\Http\Controllers\Admin\People\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\People\AccountActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** The Action tab of a student's page. */
class StudentActionController extends Controller
{
    public function __construct(private AccountActions $actions) {}

    /** PATCH /people/students/{student}/suspend */
    public function suspend(Student $student): RedirectResponse
    {
        $this->actions->suspend($student);

        return back()->with('success', "{$student->name} is suspended and signed out everywhere.");
    }

    /** PATCH /people/students/{student}/reactivate */
    public function reactivate(Student $student): RedirectResponse
    {
        $this->actions->reactivate($student);

        return back()->with('success', "{$student->name} can sign in again.");
    }

    /** POST /people/students/{student}/logout */
    public function logout(Student $student): RedirectResponse
    {
        $count = $this->actions->logout($student);

        return back()->with('success', "Signed out of {$count} ".str('device')->plural($count).'.');
    }

    /** POST /people/students/{student}/force-logout */
    public function forceLogout(Student $student): RedirectResponse
    {
        $count = $this->actions->forceLogout($student);

        return back()->with('success', "Signed out of {$count} ".str('device')->plural($count).'. The next sign-in needs a code.');
    }

    /** PUT /people/students/{student}/password */
    public function password(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $this->actions->resetPassword($student, $data['password']);

        return back()->with('success', 'Password changed. They are signed out everywhere.');
    }
}
