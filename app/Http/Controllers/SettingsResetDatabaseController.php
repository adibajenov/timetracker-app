<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\DatabaseReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class SettingsResetDatabaseController extends Controller
{
    /**
     * Owner only: delete the demo and test data (see DatabaseReset for what goes and what stays).
     */
    public function __invoke(Request $request, DatabaseReset $reset): RedirectResponse
    {
        Gate::authorize('resetDatabase', Setting::class);

        $counts = $reset->reset($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Database reset: :people people, :projects projects, :activities activities and :entries time entries removed.', $counts)]);

        return to_route('settings.edit');
    }
}
