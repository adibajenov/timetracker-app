<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\UpdateTestModeRequest;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SettingsTestModeController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Switch test mode on or off. The change is written to the audit log.
     */
    public function __invoke(UpdateTestModeRequest $request): RedirectResponse
    {
        $old = Setting::testMode();
        $new = $request->boolean('enabled');

        if ($old !== $new) {
            Setting::put(Setting::TEST_MODE, $new ? '1' : '0', $request->user());

            $this->audit->record(
                $request->user(),
                AuditAction::SettingsChanged,
                null,
                sprintf('Test mode: %s → %s', $old ? 'on' : 'off', $new ? 'on' : 'off'),
                [Setting::TEST_MODE => $old ? '1' : '0'],
                [Setting::TEST_MODE => $new ? '1' : '0'],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $new ? __('Test mode is on.') : __('Test mode is off.')]);

        return to_route('settings.edit');
    }
}
