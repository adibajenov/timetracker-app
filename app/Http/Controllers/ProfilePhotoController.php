<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profile\ProfilePhotoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProfilePhotoController extends Controller
{
    /**
     * Save a new profile picture for the signed-in person.
     */
    public function store(ProfilePhotoRequest $request): RedirectResponse
    {
        $request->user()->updateProfilePhoto($request->file('photo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile picture saved.')]);

        return back();
    }

    /**
     * Remove the signed-in person's profile picture.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->deleteProfilePhoto();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile picture removed.')]);

        return back();
    }
}
