<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profile\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the signed-in person's profile page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('profile/edit', [
            'projects' => $request->user()->projects()->orderByDesc('is_system')->orderBy('name')->get()->map(fn ($project) => [
                'name' => $project->name,
                'isManager' => (bool) $project->pivot->is_manager,
            ])->all(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Update the signed-in person's name and email.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->update($request->safe()->only(['name', 'email']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile saved.')]);

        return to_route('profile.edit');
    }
}
