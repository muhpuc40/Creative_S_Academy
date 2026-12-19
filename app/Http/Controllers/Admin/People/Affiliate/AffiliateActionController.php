<?php

namespace App\Http\Controllers\Admin\People\Affiliate;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Services\People\AccountActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/**
 * The Action tab of an affiliate's page: the LOGIN account (suspend so they can't sign in, sign out, reset password).
 * The affiliate PROGRAM status (approve / reject / suspend / reactivate the program) is AffiliateController's.
 */
class AffiliateActionController extends Controller
{
    public function __construct(private AccountActions $actions) {}

    /** PATCH /people/affiliates/{affiliate}/account/suspend */
    public function suspend(Affiliate $affiliate): RedirectResponse
    {
        $this->actions->suspend($affiliate);

        return back()->with('success', "{$affiliate->name}'s account is suspended and signed out everywhere.");
    }

    /** PATCH /people/affiliates/{affiliate}/account/reactivate */
    public function reactivate(Affiliate $affiliate): RedirectResponse
    {
        $this->actions->reactivate($affiliate);

        return back()->with('success', "{$affiliate->name} can sign in again.");
    }

    /** POST /people/affiliates/{affiliate}/account/logout */
    public function logout(Affiliate $affiliate): RedirectResponse
    {
        $count = $this->actions->logout($affiliate);

        return back()->with('success', "Signed out of {$count} ".str('device')->plural($count).'.');
    }

    /** POST /people/affiliates/{affiliate}/account/force-logout */
    public function forceLogout(Affiliate $affiliate): RedirectResponse
    {
        $count = $this->actions->forceLogout($affiliate);

        return back()->with('success', "Signed out of {$count} ".str('device')->plural($count).'. The next sign-in needs a code.');
    }

    /** PUT /people/affiliates/{affiliate}/account/password */
    public function password(Request $request, Affiliate $affiliate): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'password' => ['required', Password::min(8)->letters()->numbers()],
        ]);

        $this->actions->resetPassword($affiliate, $data['password']);

        return back()->with('success', 'Password changed. They are signed out everywhere.');
    }
}
