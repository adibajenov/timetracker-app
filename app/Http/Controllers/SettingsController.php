<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Show the global settings.
     */
    public function edit(): Response
    {
        Gate::authorize('manage', Setting::class);

        $lastChange = Setting::query()
            ->whereNotNull('updated_by')
            ->with('updatedBy')
            ->latest('updated_at')
            ->first();

        return Inertia::render('settings/edit', [
            'settings' => [
                Setting::HIGH_DAILY_HOURS_THRESHOLD => Setting::highDailyHoursThreshold(),
                Setting::TEST_MODE => Setting::testMode(),
            ],
            'canResetDatabase' => Gate::allows('resetDatabase', Setting::class),
            'lastChange' => $lastChange ? [
                'by' => $lastChange->updatedBy?->name,
                'at' => $lastChange->updated_at->format('j M Y, H:i'),
            ] : null,
        ]);
    }

    /**
     * Save the global settings. Every change is written to the audit log.
     */
    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $current = [
            Setting::HIGH_DAILY_HOURS_THRESHOLD => (string) Setting::highDailyHoursThreshold(),
        ];

        foreach ($request->validated() as $key => $value) {
            $new = (string) $value;

            if ($new === $current[$key]) {
                continue;
            }

            Setting::put($key, $new, $request->user());

            $this->audit->record(
                $request->user(),
                AuditAction::SettingsChanged,
                null,
                sprintf('%s: %s → %s', $this->label($key), $current[$key], $new),
                [$key => $current[$key]],
                [$key => $new],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('settings.edit');
    }

    private function label(string $key): string
    {
        return match ($key) {
            Setting::HIGH_DAILY_HOURS_THRESHOLD => 'High daily hours warning',
            default => $key,
        };
    }
}
