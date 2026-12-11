import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { index as timesheet } from '@/routes/timesheet';
import type { RepeatSource, Shortcut } from '@/components/time-entry-panel';

export type Me = {
    status: {
        current: { label: string };
        previous: {
            label: string;
            approved: boolean;
            editableUntil: string | null;
        };
    };
    progress: {
        expectedMinutes: number;
        loggedMinutes: number;
        percent: number;
    };
    days: {
        date: string;
        day: number;
        state: 'logged' | 'gap' | 'today' | 'future';
        minutes: number;
    }[];
    vacation: {
        takenMinutes: number;
        plannedMinutes: number;
        takenDays: number;
        plannedDays: number;
    } | null;
    shortcuts: Shortcut[];
    repeat: RepeatSource | null;
    changesByOthers: {
        id: number;
        when: string;
        who: string | null;
        action: string;
        summary: string;
        change: string;
    }[];
    hoursPerDay: number;
};

const duration = (minutes: number): string =>
    `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

const dayStyles: Record<Me['days'][number]['state'], string> = {
    logged: 'bg-primary text-primary-foreground',
    gap: 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200',
    today: 'bg-background text-foreground ring-2 ring-primary',
    future: 'bg-muted text-muted-foreground',
};

export function ThisMonthCard({
    me,
    monthLabel,
    previousMonth,
}: {
    me: Me;
    monthLabel: string;
    previousMonth: { label: string; approved: boolean; required: boolean };
}) {
    const { status, progress, days, vacation } = me;

    return (
        <section
            className="rounded-lg border bg-card shadow-xs"
            data-test="this-month"
        >
            <header className="border-b px-4 py-3">
                <h2 className="font-semibold">This month</h2>
            </header>
            <div className="space-y-4 p-4 text-sm">
                <ul className="space-y-2">
                    <li className="flex items-center justify-between gap-3">
                        <span>{monthLabel}</span>
                        <Badge variant="outline">Pending</Badge>
                    </li>
                    {previousMonth.required && (
                        <li className="flex items-center justify-between gap-3">
                            <span>
                                {status.previous.label}
                                {status.previous.editableUntil && (
                                    <span className="block text-xs text-muted-foreground">
                                        Can be edited until{' '}
                                        {status.previous.editableUntil}
                                    </span>
                                )}
                            </span>
                            <Badge
                                variant={
                                    status.previous.approved
                                        ? 'default'
                                        : 'outline'
                                }
                                data-test="previous-month"
                            >
                                {status.previous.approved
                                    ? 'Approved'
                                    : 'Not approved yet'}
                            </Badge>
                        </li>
                    )}
                </ul>

                <div data-test="progress">
                    <div className="mb-1 flex justify-between gap-2">
                        <span>Expected so far</span>
                        <span className="tabular-nums">
                            {duration(progress.loggedMinutes)}{' '}
                            <span className="font-bold text-blue-600 dark:text-blue-400">
                                of
                            </span>{' '}
                            {duration(progress.expectedMinutes)}
                        </span>
                    </div>
                    <div className="h-2 rounded-full bg-muted">
                        <div
                            className="h-2 rounded-full bg-primary"
                            style={{ width: `${progress.percent}%` }}
                        />
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {me.hoursPerDay} hours per weekday.
                    </p>
                </div>

                <div data-test="days">
                    <div className="flex flex-wrap gap-1">
                        {days.map((day) => (
                            <Link
                                key={day.date}
                                href={timesheet.url({
                                    query: { date: day.date },
                                })}
                                title={`${day.date}${day.minutes > 0 ? ` · ${duration(day.minutes)}` : ''}`}
                                aria-label={`${day.date}: ${day.state}`}
                                data-state={day.state}
                                className={cn(
                                    'flex size-6 items-center justify-center rounded text-[10px] font-medium tabular-nums',
                                    dayStyles[day.state],
                                )}
                            >
                                {day.day}
                            </Link>
                        ))}
                    </div>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Weekdays: filled = time logged, amber = nothing logged,
                        ring = today.
                    </p>
                </div>

                {vacation && (
                    <p data-test="vacation">
                        Vacation this year:{' '}
                        <span className="font-medium tabular-nums">
                            {vacation.takenDays} days
                        </span>{' '}
                        ({duration(vacation.takenMinutes)})
                        {vacation.plannedMinutes > 0 &&
                            `, ${vacation.plannedDays} more planned`}
                    </p>
                )}
            </div>
        </section>
    );
}

export function ChangesByOthers({
    changes,
}: {
    changes: Me['changesByOthers'];
}) {
    if (changes.length === 0) {
        return null;
    }

    return (
        <section
            className="rounded-lg border bg-card shadow-xs"
            data-test="changes-by-others"
        >
            <header className="border-b px-4 py-3">
                <h2 className="font-semibold">Changed by others</h2>
                <p className="text-xs text-muted-foreground">
                    Changes someone else made to your time in the last 30 days.
                </p>
            </header>
            <ul className="divide-y text-sm">
                {changes.map((change) => (
                    <li
                        key={change.id}
                        className="flex flex-wrap items-baseline gap-x-3 px-4 py-2"
                    >
                        <span className="w-28 shrink-0 text-muted-foreground">
                            {change.when}
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="font-medium">{change.action}</span>{' '}
                            by {change.who ?? 'someone'}
                            <span className="block truncate text-muted-foreground">
                                {change.summary}
                            </span>
                        </span>
                        <span className="tabular-nums">{change.change}</span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
