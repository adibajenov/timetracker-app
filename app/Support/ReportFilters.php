<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * What the Report page was asked for: the period, how to group, and the filters. Built from the
 * validated query string so that every link on the page can carry it along.
 */
final class ReportFilters
{
    public const PRESETS = ['week', 'month', 'quarter', 'year', 'custom'];

    public const GROUPS = ['period', 'resource', 'project', 'sub_project', 'activity'];

    public const PERIODS = ['day', 'week', 'month'];

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $preset,
        public readonly string $group,
        public readonly string $period,
        public readonly ?int $person,
        public readonly ?int $project,
        public readonly ?int $subProject,
        public readonly ?int $activity,
        public readonly string $billing,
        public readonly string $approval,
        public readonly bool $rollup,
        public readonly string $view,
        public readonly bool $details,
        public readonly ?CarbonImmutable $day,
    ) {}

    /**
     * @param  array<string, mixed>  $data  The validated query string.
     */
    public static function fromValidated(array $data): self
    {
        $today = now()->startOfDay()->toImmutable();
        $preset = $data['preset'] ?? 'month';

        if (! empty($data['from']) && ! empty($data['to'])) {
            $from = CarbonImmutable::parse($data['from'])->startOfDay();
            $to = CarbonImmutable::parse($data['to'])->startOfDay();
        } else {
            [$from, $to] = self::periodOf($preset === 'custom' ? 'month' : $preset, $today);
        }

        $group = $data['group'] ?? 'project';

        return new self(
            from: $from,
            to: $to,
            preset: $preset,
            group: $group,
            period: $data['period'] ?? 'day',
            person: isset($data['person']) ? (int) $data['person'] : null,
            project: isset($data['project']) ? (int) $data['project'] : null,
            subProject: isset($data['sub_project']) ? (int) $data['sub_project'] : null,
            activity: isset($data['activity']) ? (int) $data['activity'] : null,
            billing: $data['billing'] ?? 'all',
            approval: $data['approval'] ?? 'all',
            rollup: (bool) ($data['rollup'] ?? false),
            view: $data['view'] ?? 'table',
            details: (bool) ($data['details'] ?? false),
            day: empty($data['day']) ? null : CarbonImmutable::parse($data['day'])->startOfDay(),
        );
    }

    /**
     * The first and last day of the week, month, quarter or year that contains the date.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function periodOf(string $preset, CarbonImmutable $date): array
    {
        return match ($preset) {
            'week' => [$date->startOfWeek(CarbonImmutable::MONDAY), $date->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()],
            'quarter' => [$date->startOfQuarter(), $date->endOfQuarter()->startOfDay()],
            'year' => [$date->startOfYear(), $date->endOfYear()->startOfDay()],
            default => [$date->startOfMonth(), $date->endOfMonth()->startOfDay()],
        };
    }

    /**
     * The same kind of period one step earlier (-1) or later (+1), for the arrows.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function shifted(int $direction): array
    {
        return match ($this->preset) {
            'week' => [$this->from->addWeeks($direction), $this->to->addWeeks($direction)],
            'quarter' => self::periodOf('quarter', $this->from->addMonthsNoOverflow(3 * $direction)),
            'year' => self::periodOf('year', $this->from->addYears($direction)),
            'month' => self::periodOf('month', $this->from->addMonthsNoOverflow($direction)),
            default => $this->shiftedCustom($direction),
        };
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function shiftedCustom(int $direction): array
    {
        $days = (int) $this->from->diffInDays($this->to) + 1;

        return [$this->from->addDays($days * $direction), $this->to->addDays($days * $direction)];
    }
}
