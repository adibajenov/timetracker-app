import { Link } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    TriangleAlert,
} from 'lucide-react';
import {
    PeopleQuality,
    QuickActions,
    SetupGaps,
    SystemHealth,
} from '@/components/admin-overview';
import type { AdminOverviewProps } from '@/components/admin-overview';
import {
    Card,
    changeBetween,
    hours,
    MissingTimeNames,
    SplitBar,
    Stat,
} from '@/components/overview-parts';
import type { MissingPerson, Split } from '@/components/overview-parts';
import {
    ActivitiesCard,
    ApprovalCard,
    TrendCard,
} from '@/components/overview-cards';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as monthApproval } from '@/routes/month-approval';
import { index as longDays } from '@/routes/long-days';
import { index as report } from '@/routes/report';
import { index as timesheet } from '@/routes/timesheet';

export type CompanyOverviewProps = {
    month: {
        value: string;
        label: string;
        previous: string;
        next: string | null;
    };
    overview: {
        cards: {
            totalMinutes: number;
            previousTotalMinutes: number | null;
            billablePercent: number | null;
            previousBillablePercent: number | null;
            utilizationPercent: number | null;
            peopleLogging: number;
            peopleTotal: number;
        };
        projects: (Split & {
            id: number;
            name: string;
            isActive: boolean;
            isSystem: boolean;
            share: number;
        })[];
        activities: (Split & { id: number; name: string })[];
        nonClient: {
            minutes: number;
            share: number | null;
            activities: { name: string; minutes: number }[];
        };
        trend: {
            month: string;
            label: string;
            minutes: number;
            billableMinutes: number;
            billablePercent: number | null;
        }[];
        approval: {
            month: string;
            label: string;
            approved: number;
            total: number;
            waiting: number;
            waitingPeople: { id: number; name: string }[];
            people: { id: number; name: string; approved: boolean }[];
        };
        attention: {
            missingTime: MissingPerson[];
            daysOverLimit: number;
            overLimitHours: number;
            inactiveProjects: { id: number; name: string; minutes: number }[];
        };
        range: { from: string; to: string };
    };
};

export default function CompanyOverview({
    month,
    overview,
    admin,
    query = {},
}: CompanyOverviewProps & {
    admin?: AdminOverviewProps['admin'];
    query?: Record<string, string>;
}) {
    const {
        cards,
        projects,
        activities,
        nonClient,
        trend,
        approval,
        attention,
    } = overview;

    const reportLink = (extra: Record<string, string | number> = {}) =>
        report.url({
            query: {
                preset: 'custom',
                from: overview.range.from,
                to: overview.range.to,
                group: 'project',
                ...extra,
            },
        });

    const topProject = Math.max(...projects.map((p) => p.minutes), 1);
    const nothingToDo =
        approval.waiting === 0 &&
        attention.missingTime.length === 0 &&
        attention.daysOverLimit === 0 &&
        attention.inactiveProjects.length === 0;

    const percentOf = (minutes: number, total: number): string =>
        total === 0 ? '0%' : `${Math.round((minutes / total) * 100)}%`;
    const topNonClient = Math.max(
        ...nonClient.activities.map((activity) => activity.minutes),
        1,
    );

    return (
        <div className="space-y-6" data-test="company-overview">
            <div className="flex items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">
                    Company overview · {month.label}
                </h2>
                <div className="flex items-center gap-1">
                    <Button asChild variant="outline" size="icon">
                        <Link
                            href={dashboard.url({
                                query: { ...query, month: month.previous },
                            })}
                            aria-label="Previous month"
                        >
                            <ChevronLeft />
                        </Link>
                    </Button>
                    {month.next ? (
                        <Button asChild variant="outline" size="icon">
                            <Link
                                href={dashboard.url({
                                    query: { ...query, month: month.next },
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

            <div
                className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                data-test="overview-cards"
            >
                <Stat
                    label="Total hours"
                    value={hours(cards.totalMinutes)}
                    change={changeBetween(
                        cards.totalMinutes / 60,
                        cards.previousTotalMinutes === null
                            ? null
                            : cards.previousTotalMinutes / 60,
                        ' h',
                        'vs previous month',
                    )}
                />
                <Stat
                    label="Billable"
                    value={
                        cards.billablePercent === null
                            ? '–'
                            : `${cards.billablePercent}%`
                    }
                    change={changeBetween(
                        cards.billablePercent,
                        cards.previousBillablePercent,
                        ' pp',
                        'vs previous month',
                    )}
                />
                <Stat
                    label="Utilization"
                    value={
                        cards.utilizationPercent === null
                            ? '–'
                            : `${cards.utilizationPercent}%`
                    }
                    ring={cards.utilizationPercent}
                    hint="Logged vs 8 h per weekday per person"
                />
                <Stat
                    label="People logging time"
                    value={`${cards.peopleLogging} / ${cards.peopleTotal}`}
                />
            </div>

            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <Card title="Top projects">
                    <ul className="space-y-3 p-4" data-test="top-projects">
                        {projects.map((project) => (
                            <li key={project.id} className="text-sm">
                                <div className="mb-1 flex justify-between gap-2">
                                    <Link
                                        href={reportLink({
                                            project: project.id,
                                        })}
                                        className="truncate font-medium hover:underline"
                                    >
                                        {project.name}
                                        {!project.isActive && (
                                            <Badge
                                                variant="outline"
                                                className="ml-2"
                                            >
                                                Inactive
                                            </Badge>
                                        )}
                                    </Link>
                                    <span className="shrink-0 tabular-nums">
                                        {hours(project.minutes)} h ·{' '}
                                        {project.share}%
                                    </span>
                                </div>
                                <SplitBar
                                    {...project}
                                    max={topProject}
                                    track={false}
                                />
                            </li>
                        ))}
                        {projects.length === 0 && (
                            <li className="text-sm text-muted-foreground">
                                Nothing logged this month.
                            </li>
                        )}
                    </ul>
                    <p className="border-t px-4 py-2 text-xs text-muted-foreground">
                        Dark = billable, light = non-billable. Sub-projects are
                        counted under their project.
                    </p>
                </Card>

                <ActivitiesCard activities={activities} />

                <ApprovalCard approval={approval} />

                <Card title="Needs attention">
                    <ul className="divide-y text-sm" data-test="attention">
                        {attention.missingTime.length > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    No time for 3 or more weekdays in the last
                                    two weeks:{' '}
                                    <MissingTimeNames
                                        people={attention.missingTime}
                                        href={(person) =>
                                            timesheet({
                                                query: {
                                                    user: person.id,
                                                    date: person.firstDate,
                                                },
                                            })
                                        }
                                    />
                                </div>
                            </li>
                        )}
                        {approval.waiting > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    {approval.waiting}{' '}
                                    {approval.waiting === 1
                                        ? 'person is'
                                        : 'people are'}{' '}
                                    waiting for {approval.label} to be approved.{' '}
                                    <Link
                                        href={monthApproval()}
                                        className="text-primary underline-offset-4 hover:underline"
                                    >
                                        Month approval
                                    </Link>
                                </div>
                            </li>
                        )}
                        {attention.daysOverLimit > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    {attention.daysOverLimit} person-day
                                    {attention.daysOverLimit === 1
                                        ? ''
                                        : 's'}{' '}
                                    above {attention.overLimitHours} h in{' '}
                                    {month.label}.{' '}
                                    <Link
                                        href={longDays({
                                            query: { month: month.value },
                                        })}
                                        className="text-primary underline-offset-4 hover:underline"
                                    >
                                        Review
                                    </Link>
                                </div>
                            </li>
                        )}
                        {attention.inactiveProjects.length > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    Time on inactive projects:{' '}
                                    {attention.inactiveProjects
                                        .map((project) => project.name)
                                        .join(', ')}
                                </div>
                            </li>
                        )}
                        {nothingToDo && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-positive" />
                                <div>You are all caught up.</div>
                            </li>
                        )}
                    </ul>
                </Card>
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <TrendCard trend={trend} current={month.value} />

                <Card title={`Non-client time · ${hours(nonClient.minutes)} h`}>
                    <div
                        className="space-y-3 p-4 text-sm"
                        data-test="non-client"
                    >
                        {nonClient.share !== null && (
                            <p className="text-muted-foreground">
                                Internal project: {nonClient.share}% of all time
                            </p>
                        )}
                        <ul className="space-y-3">
                            {nonClient.activities.map((activity) => (
                                <li key={activity.name}>
                                    <div className="mb-1 flex justify-between gap-2">
                                        <span className="truncate">
                                            {activity.name}
                                        </span>
                                        <span className="shrink-0 tabular-nums">
                                            {hours(activity.minutes)} h ·{' '}
                                            {percentOf(
                                                activity.minutes,
                                                nonClient.minutes,
                                            )}
                                        </span>
                                    </div>
                                    <div className="h-2 rounded-full bg-muted">
                                        <div
                                            className="h-2 rounded-full bg-chart-2"
                                            style={{
                                                width: `${(activity.minutes / topNonClient) * 100}%`,
                                            }}
                                        />
                                    </div>
                                </li>
                            ))}
                            {nonClient.activities.length === 0 && (
                                <li className="text-muted-foreground">
                                    No Internal time this month.
                                </li>
                            )}
                        </ul>
                    </div>
                </Card>

                {admin && <PeopleQuality admin={admin} />}
            </div>

            {admin && (
                <>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <SetupGaps admin={admin} />
                        <SystemHealth admin={admin} />
                    </div>

                    <QuickActions />
                </>
            )}
        </div>
    );
}
