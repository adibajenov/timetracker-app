<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PersonInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where a new person sets their first password, from the link in their invitation email.
 */
class InvitationController extends Controller
{
    public function __construct(private PersonInvitations $invitations) {}

    public function show(Request $request, User $user): Response
    {
        $valid = $this->invitations->isCurrent($user, $request->query('v'));

        return Inertia::render('auth/reset-password', [
            'email' => $user->email,
            'token' => '',
            'linkValid' => $valid,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'submitUrl' => $valid ? $request->fullUrl() : null,
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        abort_unless($this->invitations->isCurrent($user, $request->query('v')), 403);

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user->forceFill(['password' => Hash::make($data['password'])])->save();

        return to_route('login')->with('status', __('Your password has been set. You can now sign in.'));
    }
}
