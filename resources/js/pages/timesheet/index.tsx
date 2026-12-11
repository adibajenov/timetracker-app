import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import TimeEntryPanel, {
    duration,
    type TimeEntryPanelProps,
} from '@/components/time-entry-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { cn } from '@/lib/utils';
import { index } from '@/routes/timesheet';

type Day = {
    date: string;
    day: number;
    inMonth: boolean;
    total: number;
    isToday: boolean;
    isGap: boolean;
};

type Props = Omit<TimeEntryPanelProps, 'navigate' | 'returnTo'> & {
    people: { id: number; name: string }[];
    calendar: {
        label: string;
        weeks: Day[][];
        monthTotal: number;
        previous: string;
        next: string;
    };
};

const statusLabel = {
    open: 'Pending',
    approved: 'Approved',
    locked: 'Locked',
};

export default function Timesheet(props: Props) {
    const { person, people, date, calendar } = props;

    const go = (to: string) => {
        router.get(
            index.url({
                query: {
                    date: to,
                    ...(person.isSelf ? {} : { user: person.id }),
                },
            }),
            {},
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Timesheet" />

            <div className="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-bold tracking-tight">
                        Timesheet
                    </h1>
                    {people.length > 0 && (
                        <label className="flex items-center gap-2 text-sm text-muted-foreground">
                            Person
                            <NativeSelect
                                value={String(person.id)}
                                onChange={(event) =>
                                    router.get(
                                        index.url({
                                            query: { user: event.target.value },
                                        }),
                                    )
                                }
                                className="w-52"
                                data-test="person-select"
                            >
                                {people.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                    )}
                </div>

                {!person.isSelf && (
                    <div
                        role="status"
                        className="rounded-lg border border-primary/30 bg-primary/10 px-4 py-2 text-sm text-accent-foreground"
                        data-test="viewing-banner"
                    >
                        Viewing {person.name}
                    </div>
                )}

                <TimeEntryPanel {...props} navigate={go} />

                <section className="rounded-lg border bg-card p-4 shadow-xs">
                    <header className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <h2 className="text-lg font-semibold">
                                {calendar.label}
                            </h2>
                            <Badge
                                variant={
                                    props.month.status === 'open'
                                        ? 'default'
                                        : 'secondary'
                                }
                                data-test="month-status"
                            >
                                {statusLabel[props.month.status]}
                            </Badge>
                        </div>
                        <div className="flex items-center gap-3">
                            <span
                                className="text-sm text-muted-foreground"
                                data-test="month-total"
                            >
                                Month total{' '}
                                <b className="text-foreground">
                                    {duration(calendar.monthTotal)}
                                </b>
                            </span>
                            <div className="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Previous month"
                                    onClick={() => go(calendar.previous)}
                                >
                                    <ChevronLeft />
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Next month"
                                    onClick={() => go(calendar.next)}
                                >
                                    <ChevronRight />
                                </Button>
                            </div>
                        </div>
                    </header>

                    <div className="grid grid-cols-7 gap-1.5 text-center text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                        {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(
                            (name, column) => (
                                <div
                                    key={name}
                                    className={cn(
                                        'pb-1',
                                        column >= 5 &&
                                            'text-muted-foreground/40',
                                    )}
                                >
                                    {name}
                                </div>
                            ),
                        )}
                    </div>
                    <div
                        className="grid grid-cols-7 gap-1.5"
                        data-test="calendar"
                    >
                        {calendar.weeks.flat().map((day, position) => (
                            <button
                                key={day.date}
                                type="button"
                                onClick={() => go(day.date)}
                                aria-label={day.date}
                                aria-current={
                                    day.date === date ? 'date' : undefined
                                }
                                data-gap={day.isGap || undefined}
                                className={cn(
                                    'flex min-h-16 flex-col items-start rounded-lg border p-2 text-left text-sm transition-colors hover:border-primary/50 hover:bg-primary/5',
                                    position % 7 >= 5 &&
                                        day.inMonth &&
                                        'bg-muted/25',
                                    !day.inMonth &&
                                        'border-transparent text-muted-foreground/40 hover:border-transparent',
                                    day.isGap &&
                                        'border-amber-200 bg-amber-50 dark:border-amber-300/30 dark:bg-amber-700/10',
                                    day.date === date &&
                                        'border-primary bg-primary/10 ring-2 ring-primary/30',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex size-6 items-center justify-center rounded-full text-xs',
                                        position % 7 >= 5 &&
                                            day.inMonth &&
                                            !day.isToday &&
                                            'text-muted-foreground/50',
                                        day.isToday &&
                                            'bg-primary font-bold text-primary-foreground',
                                    )}
                                >
                                    {day.day}
                                </span>
                                {day.total > 0 && (
                                    <span className="mt-auto rounded bg-primary/15 px-1.5 py-0.5 text-xs font-semibold text-accent-foreground">
                                        {duration(day.total)}
                                    </span>
                                )}
                            </button>
                        ))}
                    </div>
                    <p className="mt-3 text-xs text-muted-foreground">
                        Weekdays in the past with no time logged are
                        highlighted. Weekends are shaded lightly; time can still
                        be logged on them.
                    </p>
                </section>
            </div>
        </>
    );
}

Timesheet.layout = {
    breadcrumbs: [
        {
            title: 'Timesheet',
            href: index(),
        },
    ],
};
