import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import PeopleTabs from '@/components/people-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { check, index as longDays, review, unreview } from '@/routes/long-days';
import { show as showPerson } from '@/routes/people';
import { index as report } from '@/routes/report';
import { index as timesheet } from '@/routes/timesheet';

type Entry = {
    id: number;
    project: string;
    activity: string;
    minutes: number;
};

type Day = {
    id: number;
    name: string;
    date: string;
    minutes: number;
    entries: Entry[];
    otherMinutes: number;
    reviewed: boolean;
    reviewedBy: string | null;
    reviewedAt: string | null;
    asked: boolean;
};

type Props = {
    canOpenTimesheet: boolean;
    limitHours: number;
    month: {
        value: string;
        label: string;
        previous: string;
        next: string | null;
    };
    days: Day[];
};

const duration = (minutes: number): string =>
    `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

const dayLabel = (date: string): string =>
    new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    });

export default function LongDays({
    canOpenTimesheet,
    limitHours,
    month,
    days,
}: Props) {
    const open = (day: Day) =>
        timesheet({ query: { user: day.id, date: day.date } });

    const reportLink = (day: Day) =>
        report.url({
            query: {
                preset: 'custom',
                from: day.date,
                to: day.date,
                person: day.id,
                details: 1,
            },
        });

    return (
        <>
            <Head title="Long days" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <PeopleTabs />

                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Long days · {month.label}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Days on which a person&apos;s time adds up to more
                            than {limitHours} hours. Check the day, ask the
                            person to check it, or mark it as correct (it counts
                            as correct until the day&apos;s total changes).
                        </p>
                    </div>
                    <div className="flex items-center gap-1">
                        <Button asChild variant="outline" size="icon">
                            <Link
                                href={longDays({
                                    query: { month: month.previous },
                                })}
                                aria-label="Previous month"
                            >
                                <ChevronLeft />
                            </Link>
                        </Button>
                        {month.next ? (
                            <Button asChild variant="outline" size="icon">
                                <Link
                                    href={longDays({
                                        query: { month: month.next },
                                    })}
                                    aria-label="Next month"
                                >
                                    <ChevronRight />
                                </Link>
                            </Button>
                        ) : (
                            <Button variant="outline" size="icon" disabled>
                                <ChevronRight />
                            </Button>
                        )}
                    </div>
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm" data-test="long-days">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Person
                                </th>
                                <th className="px-4 py-2 font-medium">Date</th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Day total
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Entries
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {days.map((day) => (
                                <tr
                                    key={`${day.id}-${day.date}`}
                                    className="border-t align-top"
                                    data-test="long-day-row"
                                    data-reviewed={day.reviewed}
                                >
                                    <td className="px-4 py-3 font-medium">
                                        <Link
                                            href={
                                                canOpenTimesheet
                                                    ? open(day)
                                                    : showPerson(day.id)
                                            }
                                            className="hover:underline"
                                        >
                                            {day.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap">
                                        {dayLabel(day.date)}
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold whitespace-nowrap tabular-nums">
                                        {duration(day.minutes)}
                                    </td>
                                    <td className="px-4 py-3">
                                        <ul className="space-y-0.5 text-muted-foreground">
                                            {day.entries.map((entry) => (
                                                <li key={entry.id}>
                                                    {entry.project} ·{' '}
                                                    {entry.activity} ·{' '}
                                                    <span className="tabular-nums">
                                                        {duration(
                                                            entry.minutes,
                                                        )}
                                                    </span>
                                                </li>
                                            ))}
                                            {day.otherMinutes > 0 && (
                                                <li>
                                                    Other projects:{' '}
                                                    <span className="tabular-nums">
                                                        {duration(
                                                            day.otherMinutes,
                                                        )}
                                                    </span>
                                                </li>
                                            )}
                                        </ul>
                                    </td>
                                    <td className="px-4 py-3">
                                        {day.reviewed ? (
                                            <div className="space-y-1">
                                                <Badge>Reviewed</Badge>
                                                <div className="text-xs text-muted-foreground">
                                                    {day.reviewedBy},{' '}
                                                    {day.reviewedAt}
                                                </div>
                                            </div>
                                        ) : (
                                            <Badge variant="outline">
                                                Open
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex flex-wrap justify-end gap-2">
                                            {canOpenTimesheet && (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link href={open(day)}>
                                                        Open timesheet
                                                    </Link>
                                                </Button>
                                            )}
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link href={reportLink(day)}>
                                                    View in Report
                                                </Link>
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={day.asked}
                                                onClick={() =>
                                                    router.post(
                                                        check.url([
                                                            day.id,
                                                            day.date,
                                                        ]),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                                data-test="ask-to-check"
                                            >
                                                {day.asked
                                                    ? 'Asked to check'
                                                    : 'Ask to check'}
                                            </Button>
                                            {day.reviewed ? (
                                                <Button
                                                    size="sm"
                                                    variant="secondary"
                                                    onClick={() =>
                                                        router.delete(
                                                            unreview.url([
                                                                day.id,
                                                                day.date,
                                                            ]),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                    data-test="undo-review"
                                                >
                                                    Undo
                                                </Button>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(
                                                            review.url([
                                                                day.id,
                                                                day.date,
                                                            ]),
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                    data-test="mark-ok"
                                                >
                                                    Mark as OK
                                                </Button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {days.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        No days above {limitHours} h in{' '}
                                        {month.label}.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

LongDays.layout = {
    breadcrumbs: [{ title: 'Long days', href: longDays() }],
};
