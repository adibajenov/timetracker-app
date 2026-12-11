<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ReportBuilder;
use App\Support\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Report: time per group, as a table or a calendar, with the individual entries behind it.
 * Everyone can open it; what they see is limited to the time they may see.
 */
class ReportController extends Controller
{
    public function __construct(private ReportBuilder $report) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        $data = $request->validate([
            'preset' => ['nullable', Rule::in(ReportFilters::PRESETS)],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_with:to'],
            'to' => ['nullable', 'date_format:Y-m-d', 'required_with:from', 'after_or_equal:from', fn ($attribute, $value, $fail) => $request->filled('from') && CarbonImmutable::parse($request->query('from'))->diffInDays(CarbonImmutable::parse($value)) > 1100 ? $fail(__('Choose a period of at most three years.')) : null],
            'group' => ['nullable', Rule::in(ReportFilters::GROUPS)],
            'period' => ['nullable', Rule::in(ReportFilters::PERIODS)],
            'person' => ['nullable', 'integer'],
            'project' => ['nullable', 'integer'],
            'sub_project' => ['nullable', 'integer'],
            'activity' => ['nullable', 'integer'],
            'billing' => ['nullable', Rule::in(['all', 'billable', 'non_billable'])],
            'approval' => ['nullable', Rule::in(['all', 'approved', 'not_approved'])],
            'rollup' => ['nullable', 'boolean'],
            'view' => ['nullable', Rule::in(['table', 'calendar'])],
            'details' => ['nullable', 'boolean'],
            'day' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $filters = ReportFilters::fromValidated($data);

        $summary = $this->report->summary($actor, $filters);

        $props = [
            'filters' => [
                'preset' => $filters->preset,
                'from' => $filters->from->toDateString(),
                'to' => $filters->to->toDateString(),
                'group' => $filters->group,
                'period' => $filters->period,
                'person' => (string) ($filters->person ?? ''),
                'project' => (string) ($filters->project ?? ''),
                'sub_project' => (string) ($filters->subProject ?? ''),
                'activity' => (string) ($filters->activity ?? ''),
                'billing' => $filters->billing,
                'approval' => $filters->approval,
                'rollup' => $filters->rollup,
                'view' => $filters->view,
                'details' => $filters->details,
            ],
            'rangeLabel' => $this->rangeLabel($filters),
            'previous' => $this->shift($filters, -1),
            'next' => $this->shift($filters, 1),
            'options' => $this->report->options($actor, $filters),
            'summary' => $summary,
            'canFilterByPerson' => $this->report->canFilterByPerson($actor),
        ];

        if ($filters->view === 'calendar') {
            return Inertia::render('report/index', $props + $this->calendar($actor, $filters));
        }

        return Inertia::render('report/index', $props + ($filters->details
            ? ['details' => $this->paginated($this->report->details($actor, $filters))]
            : ['groups' => $this->report->groups($actor, $filters)]));
    }

    /**
     * The month grid for the month of the selected day (or the start of the period), with the
     * hours per day inside the period and the entries of the selected day below it.
     *
     * @return array<string, mixed>
     */
    private function calendar(User $actor, ReportFilters $filters): array
    {
        $month = ($filters->day ?? $filters->from)->startOfMonth();
        $perDay = $this->report->perDay($actor, $filters);

        $weeks = [];
        $day = $month->startOfWeek(CarbonImmutable::MONDAY);
        $end = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();

        while ($day->lte($end)) {
            $inRange = $day->isSameMonth($month) && $day->between($filters->from, $filters->to);
            $totals = $inRange ? $perDay->get($day->toDateString()) : null;

            $weeks[] = [
                'date' => $day->toDateString(),
                'day' => $day->day,
                'inMonth' => $day->isSameMonth($month),
                'inRange' => $inRange,
                'total' => $totals['total'] ?? 0,
                'billable' => $totals['billable'] ?? 0,
            ];

            $day = $day->addDay();
        }

        $monthTotals = $perDay->filter(fn ($value, $date) => str_starts_with($date, $month->format('Y-m')));

        $selected = $filters->day !== null && $filters->day->between($filters->from, $filters->to) ? $filters->day : null;

        return [
            'calendar' => [
                'label' => $month->format('F Y'),
                'month' => $month->toDateString(),
                'weeks' => array_chunk($weeks, 7),
                'total' => (int) $monthTotals->sum('total'),
                'billable' => (int) $monthTotals->sum('billable'),
                'previous' => $month->subMonthNoOverflow()->endOfMonth()->gte($filters->from) ? $month->subMonthNoOverflow()->toDateString() : null,
                'next' => $month->addMonthNoOverflow()->lte($filters->to) ? $month->addMonthNoOverflow()->toDateString() : null,
                'selected' => $selected?->toDateString(),
            ],
            'details' => $selected === null ? null : $this->paginated($this->report->details($actor, $filters, $selected)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paginated(LengthAwarePaginator $page): array
    {
        return [
            'rows' => $page->items(),
            'from' => $page->firstItem() ?? 0,
            'to' => $page->lastItem() ?? 0,
            'total' => $page->total(),
            'previousUrl' => $page->previousPageUrl(),
            'nextUrl' => $page->nextPageUrl(),
        ];
    }

    /**
     * The period one step earlier or later, as the from and to dates the arrows link to.
     *
     * @return array{from: string, to: string}
     */
    private function shift(ReportFilters $filters, int $direction): array
    {
        [$from, $to] = $filters->shifted($direction);

        return ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    private function rangeLabel(ReportFilters $filters): string
    {
        return $filters->from->isSameYear($filters->to)
            ? $filters->from->format('j M').' – '.$filters->to->format('j M Y')
            : $filters->from->format('j M Y').' – '.$filters->to->format('j M Y');
    }
}
