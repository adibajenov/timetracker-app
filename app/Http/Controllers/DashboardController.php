<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\MonthApproval;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\AdminOverview;
use App\Services\CompanyOverview;
use App\Services\ManagerOverview;
use App\Services\PersonalOverview;
use App\Support\MonthWindow;
use App\Support\TimesheetPanel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home page: how the person's time looks today, this week and this month, and what needs
 * their attention. It only reads; everything is changed on the Timesheet.
 */
class DashboardController extends Controller
{
    /**
     * How many days back the "days without time" reminder looks.
     */
    private const LOOKBACK_DAYS = 14;

    public function index(Request $request, TimesheetPanel $panel, CompanyOverview $overview, AdminOverview $adminOverview, ManagerOverview $managerOverview, PersonalOverview $personal): Response
    {
        $user = $request->user();
        $today = now()->startOfDay()->toImmutable();

        $previous = $today->startOfMonth()->subMonthNoOverflow();
        $tracksTime = $user->role !== UserRole::Owner;

        $isAdmin = $user->role === UserRole::Admin;

        if (! $tracksTime) {
            return Inertia::render('dashboard', [
                'userName' => $user->name,
                'tracksTime' => false,
                'today' => $today->toDateString(),
                'admin' => $adminOverview->for(),
            ] + $this->company($request, $today, $overview));
        }

        $adminOnly = $isAdmin && ! $user->managesAnyProject();

        if ($isAdmin && ($adminOnly || $request->query('tab') === 'administration')) {
            return Inertia::render('dashboard', [
                'userName' => $user->name,
                'tracksTime' => true,
                'tab' => 'administration',
                'withTabs' => ! $adminOnly,
                'today' => $today->toDateString(),
                'admin' => $adminOverview->for(),
            ] + $this->company($request, $today, $overview));
        }

        $query = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $day = CarbonImmutable::parse($query['date'] ?? $today->toDateString())->startOfDay();

        $weekStart = $today->startOfWeek(CarbonImmutable::MONDAY);
        $monthStart = $today->startOfMonth();

        $sum = fn (CarbonImmutable $from, CarbonImmutable $to, ?bool $billable = null) => (int) TimeEntry::query()
            ->where('user_id', $user->getKey())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->when($billable !== null, fn ($query) => $query->where('billable', $billable))
            ->sum('duration_minutes');

        $monthTotal = $sum($monthStart, $monthStart->endOfMonth());
        $monthBillable = $sum($monthStart, $monthStart->endOfMonth(), true);

        $byProject = TimeEntry::query()
            ->where('user_id', $user->getKey())
            ->whereBetween('date', [$monthStart->toDateString(), $monthStart->endOfMonth()->toDateString()])
            ->with('project.parent')
            ->get()
            ->groupBy(fn (TimeEntry $entry) => $entry->project->parent?->name ?? $entry->project->name)
            ->map(fn ($entries, $name) => ['name' => $name, 'minutes' => (int) $entries->sum('duration_minutes')])
            ->sortByDesc('minutes')
            ->take(5)
            ->values();

        $isManager = ! $isAdmin && $user->managesAnyProject();

        if ($isManager && $request->query('tab') === 'my-projects') {
            $month = $this->monthFrom($request, $today);

            return Inertia::render('dashboard', [
                'userName' => $user->name,
                'tracksTime' => true,
                'tab' => 'my-projects',
                'today' => $today->toDateString(),
                'month' => $this->monthMeta($month, $today),
                'manager' => $managerOverview->for($user, $month),
            ]);
        }

        return Inertia::render('dashboard', ($isAdmin || $isManager ? ['tab' => 'my-time', 'canAdminister' => $isAdmin] : []) + [
            'userName' => $user->name,
            'tracksTime' => true,
            'person' => ['id' => $user->getKey(), 'name' => $user->name, 'isSelf' => true],
            'panel' => $panel->props($user, $day),
            'today' => $today->toDateString(),
            'totals' => [
                'today' => $sum($today, $today),
                'week' => $sum($weekStart, $weekStart->endOfWeek(CarbonImmutable::SUNDAY)),
                'month' => $monthTotal,
                'billablePercent' => $monthTotal === 0 ? null : (int) round($monthBillable / $monthTotal * 100),
            ],
            'me' => $personal->for($user, $today, $day),
            'monthLabel' => $monthStart->format('F Y'),
            'byProject' => $byProject->all(),
            'missingDays' => $this->missingDays($user, $today),
            'previousMonth' => [
                'label' => $previous->format('F Y'),
                'approved' => MonthApproval::isApproved($user, $previous),
                'required' => true,
            ],
        ]);
    }

    /**
     * The month picker and the company-wide figures, for the Owner and for the Admin's
     * Administration tab.
     *
     * @return array<string, mixed>
     */
    private function company(Request $request, CarbonImmutable $today, CompanyOverview $overview): array
    {
        $month = $this->monthFrom($request, $today);

        return [
            'month' => $this->monthMeta($month, $today),
            'overview' => $overview->for($month),
        ];
    }

    /**
     * The month asked for (the current one by default); a future month is rejected.
     */
    private function monthFrom(Request $request, CarbonImmutable $today): CarbonImmutable
    {
        $input = $request->validate(['month' => ['nullable', 'date_format:Y-m', 'before_or_equal:'.$today->format('Y-m')]]);

        return CarbonImmutable::createFromFormat('Y-m-d', ($input['month'] ?? $today->format('Y-m')).'-01')->startOfDay();
    }

    /**
     * @return array{value: string, label: string, previous: string, next: string|null}
     */
    private function monthMeta(CarbonImmutable $month, CarbonImmutable $today): array
    {
        return [
            'value' => $month->format('Y-m'),
            'label' => $month->format('F Y'),
            'previous' => $month->subMonthNoOverflow()->format('Y-m'),
            'next' => $month->lt($today->startOfMonth()) ? $month->addMonthNoOverflow()->format('Y-m') : null,
        ];
    }

    /**
     * Weekdays in the last two weeks (inside the months that can still be changed) with no
     * time logged, so gaps are easy to spot and fill.
     *
     * @return array{count: int, latest: string|null}
     */
    private function missingDays(User $user, CarbonImmutable $today): array
    {
        $from = $today->subDays(self::LOOKBACK_DAYS)->max(MonthWindow::earliest()->toImmutable());
        $to = $today->subDay();

        $logged = TimeEntry::query()
            ->where('user_id', $user->getKey())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->pluck('date')
            ->map(fn ($date) => $date->toDateString())
            ->unique()
            ->all();

        $missing = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            if ($day->isWeekday() && ! in_array($day->toDateString(), $logged, true)
                && MonthWindow::status($user, $day) === MonthWindow::OPEN) {
                $missing[] = $day->toDateString();
            }
        }

        return ['count' => count($missing), 'latest' => $missing === [] ? null : end($missing)];
    }
}
