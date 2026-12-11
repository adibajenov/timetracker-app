import { Link } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    TriangleAlert,
} from 'lucide-react';
import {
    ActivitiesCard,
    ApprovalCard,
    TrendCard,
} from '@/components/overview-cards';
import type { ApprovalData } from '@/components/overview-cards';
import {
    Card,
    changeBetween,
    hours,
    MissingTimeNames,
    SplitBar,
    Stat,
} from '@/components/overview-parts';
import type { MissingPerson, Split } from '@/components/overview-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as longDays } from '@/routes/long-days';
import { index as missingTime } from '@/routes/missing-time';
import { index as monthApproval } from '@/routes/month-approval';
import { show as showPerson } from '@/routes/people';
import { show as showProject } from '@/routes/projects';
import { index as report } from '@/routes/report';

type Named = { id: number; name: string };

export type ManagerOverviewProps = {
    month: {
        value: string;
        label: string;
        previous: string;
        next: string | null;
    };
    manager: {
        cards: {
            totalMinutes: number;
            previousTotalMinutes: number | null;
            billablePercent: number | null;
            previousBillablePercent: number | null;
            peopleLogging: number;
            peopleTotal: number;
        };
        projects: (Split &
            Named & { isActive: boolean; share: number; people: number })[];
        activities: (Split & Named)[];
        trend: {
            month: string;
            label: string;
            minutes: number;
            billablePercent: number | null;
        }[];
        approval: ApprovalData;
        attention: {
            missingTime: MissingPerson[];
            longDays: number;
            editedEndedMonths: number;
            projectsWithoutPeople: Named[];
            quietProjects: Named[];
            inactiveWithTime: Named[];
            quietDays: number;
        };
        range: { from: string; to: string };
    };
};

const names = (items: Named[]): string =>
    items.map((item) => item.name).join(', ');

export default function ManagerOverview({
    month,
    manager,
}: ManagerOverviewProps) {
    const { cards, projects, activities, trend, approval, attention } = manager;

    const reportLink = (extra: Record<string, string | number> = {}) =>
        report.url({
            query: {
                preset: 'custom',
                from: manager.range.from,
                to: manager.range.to,
                group: 'project',
                ...extra,
            },
        });

    const topProject = Math.max(...projects.map((p) => p.minutes), 1);
    const nothingToDo =
        approval.waiting === 0 &&
        attention.missingTime.length === 0 &&
        attention.longDays === 0 &&
        attention.editedEndedMonths === 0 &&
        attention.projectsWithoutPeople.length === 0 &&
        attention.quietProjects.length === 0 &&
        attention.inactiveWithTime.length === 0;

    return (
        <div className="space-y-6" data-test="manager-overview">
            <div className="flex items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">
                    My projects · {month.label}
                </h2>
                <div className="flex items-center gap-1">
                    <Button asChild variant="outline" size="icon">
                        <Link
                            href={dashboard.url({
                                query: {
                                    tab: 'my-projects',
                                    month: month.previous,
                                },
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
                                    query: {
                                        tab: 'my-projects',
                                        month: month.next,
                                    },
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
                className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                data-test="manager-cards"
            >
                <Stat
                    label="Hours on my projects"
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
                    label="People logging time"
                    value={`${cards.peopleLogging} / ${cards.peopleTotal}`}
                    hint="On my projects this month"
                />
            </div>

            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <Card title="My projects">
                    <ul className="space-y-3 p-4" data-test="my-projects">
                        {projects.map((project) => (
                            <li key={project.id} className="text-sm">
                                <div className="mb-1 flex justify-between gap-2">
                                    <Link
                                        href={showProject.url(project.id)}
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
                                        {project.people}{' '}
                                        {project.people === 1
                                            ? 'person'
                                            : 'people'}
                                    </span>
                                </div>
                                <SplitBar
                                    {...project}
                                    max={topProject}
                                    track={false}
                                />
                                <div className="mt-1 text-xs">
                                    <Link
                                        href={reportLink({
                                            project: project.id,
                                        })}
                                        className="text-primary underline-offset-4 hover:underline"
                                    >
                                        Open in Report
                                    </Link>
                                </div>
                            </li>
                        ))}
                        {projects.length === 0 && (
                            <li className="text-sm text-muted-foreground">
                                Nothing logged this month.
                            </li>
                        )}
                    </ul>
                    <p className="border-t px-4 py-2 text-xs text-muted-foreground">
                        Dark = billable, light = non-billable. Only time on the
                        projects you manage is counted.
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
                                    No time at all for 3 or more weekdays in the
                                    last two weeks:{' '}
                                    <MissingTimeNames
                                        people={attention.missingTime}
                                        href={(person) => showPerson(person.id)}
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
                        {attention.longDays > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    {attention.longDays} person-day
                                    {attention.longDays === 1 ? '' : 's'} above
                                    8 h on your projects in {month.label}.{' '}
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
                        {attention.editedEndedMonths > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    {attention.editedEndedMonths} edit
                                    {attention.editedEndedMonths === 1
                                        ? ''
                                        : 's'}{' '}
                                    to ended months on your projects in the last{' '}
                                    {attention.quietDays} days.
                                </div>
                            </li>
                        )}
                        {attention.projectsWithoutPeople.length > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    No people assigned:{' '}
                                    {names(attention.projectsWithoutPeople)}
                                </div>
                            </li>
                        )}
                        {attention.quietProjects.length > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    No time in {attention.quietDays} days:{' '}
                                    {names(attention.quietProjects)}
                                </div>
                            </li>
                        )}
                        {attention.inactiveWithTime.length > 0 && (
                            <li className="flex items-start gap-3 px-4 py-3">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    Time on inactive projects:{' '}
                                    {names(attention.inactiveWithTime)}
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
                <TrendCard
                    trend={trend}
                    current={month.value}
                    className="lg:col-span-2"
                />

                <Card title="Quick links">
                    <ul
                        className="space-y-2 p-4 text-sm"
                        data-test="quick-links"
                    >
                        <li>
                            <Link
                                href={monthApproval()}
                                className="text-primary underline-offset-4 hover:underline"
                            >
                                Month approval
                            </Link>
                        </li>
                        <li>
                            <Link
                                href={missingTime()}
                                className="text-primary underline-offset-4 hover:underline"
                            >
                                Missing time
                            </Link>
                        </li>
                        <li>
                            <Link
                                href={longDays({
                                    query: { month: month.value },
                                })}
                                className="text-primary underline-offset-4 hover:underline"
                            >
                                Long days
                            </Link>
                        </li>
                        <li>
                            <Link
                                href={report()}
                                className="text-primary underline-offset-4 hover:underline"
                            >
                                Report
                            </Link>
                        </li>
                    </ul>
                </Card>
            </div>
        </div>
    );
}
