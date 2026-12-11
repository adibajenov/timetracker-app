import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, TriangleAlert } from 'lucide-react';
import TimeEntryPanel, {
    type TimeEntryPanelProps,
} from '@/components/time-entry-panel';
import type { AdminOverviewProps } from '@/components/admin-overview';
import CompanyOverview, {
    type CompanyOverviewProps,
} from '@/components/company-overview';
import ManagerOverview, {
    type ManagerOverviewProps,
} from '@/components/manager-overview';
import {
    ChangesByOthers,
    type Me,
    ThisMonthCard,
} from '@/components/personal-overview';
import DashboardTabs from '@/components/dashboard-tabs';
import { dashboard } from '@/routes';
import { index as timesheet } from '@/routes/timesheet';

type OwnerProps = CompanyOverviewProps &
    AdminOverviewProps & {
        userName: string;
        tracksTime: false;
        today: string;
    };

type AdminProps = CompanyOverviewProps &
    AdminOverviewProps & {
        userName: string;
        tracksTime: true;
        tab: 'administration';
        /** False for an Admin who manages no project: there is no "My time" tab to switch to. */
        withTabs: boolean;
        today: string;
    };

type TrackerProps = {
    userName: string;
    tracksTime: true;
    tab?: 'my-time';
    canAdminister?: boolean;
    person: TimeEntryPanelProps['person'];
    panel: Omit<TimeEntryPanelProps, 'person' | 'navigate' | 'returnTo'>;
    today: string;
    totals: {
        today: number;
        week: number;
        month: number;
        billablePercent: number | null;
    };
    monthLabel: string;
    byProject: { name: string; minutes: number }[];
    missingDays: { count: number; latest: string | null };
    previousMonth: { label: string; approved: boolean; required: boolean };
    me: Me;
};

type ManagerProps = ManagerOverviewProps & {
    userName: string;
    tracksTime: true;
    tab: 'my-projects';
    today: string;
};

type Props = OwnerProps | AdminProps | ManagerProps | TrackerProps;

const duration = (minutes: number): string =>
    `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

function Stat({
    label,
    value,
    hint,
}: {
    label: string;
    value: string;
    hint?: string;
}) {
    return (
        <div className="rounded-lg border bg-card p-4 shadow-xs">
            <div className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                {label}
            </div>
            <div className="mt-1 text-2xl font-bold tracking-tight tabular-nums">
                {value}
            </div>
            {hint && (
                <div className="mt-0.5 text-xs text-muted-foreground">
                    {hint}
                </div>
            )}
        </div>
    );
}

function OwnerDashboard({ month, overview, admin }: OwnerProps) {
    return (
        <>
            <Head title="Dashboard" />

            <div className="mx-auto w-full max-w-7xl space-y-6 p-4 md:p-6">
                <CompanyOverview
                    month={month}
                    overview={overview}
                    admin={admin}
                />
            </div>
        </>
    );
}

function AdminDashboard({ month, overview, admin, withTabs }: AdminProps) {
    return (
        <>
            <Head title="Dashboard" />

            <div className="mx-auto w-full max-w-7xl space-y-6 p-4 md:p-6">
                {withTabs && (
                    <DashboardTabs set="admin" current="administration" />
                )}

                <CompanyOverview
                    month={month}
                    overview={overview}
                    admin={admin}
                    query={{ tab: 'administration' }}
                />
            </div>
        </>
    );
}

function ManagerDashboard({ month, manager }: ManagerProps) {
    return (
        <>
            <Head title="Dashboard" />

            <div className="mx-auto w-full max-w-7xl space-y-6 p-4 md:p-6">
                <DashboardTabs set="manager" current="my-projects" />

                <ManagerOverview month={month} manager={manager} />
            </div>
        </>
    );
}

export default function Dashboard(props: Props) {
    if (!props.tracksTime) {
        return <OwnerDashboard {...props} />;
    }

    if (props.tab === 'administration') {
        return <AdminDashboard {...props} />;
    }

    if (props.tab === 'my-projects') {
        return <ManagerDashboard {...props} />;
    }

    return <TrackerDashboard {...props} />;
}

function TrackerDashboard({
    tab,
    canAdminister,
    person,
    panel,
    totals,
    monthLabel,
    byProject,
    missingDays,
    previousMonth,
    me,
}: TrackerProps) {
    const topProject = Math.max(
        ...byProject.map((project) => project.minutes),
        1,
    );
    const nothingToDo = missingDays.count === 0;

    return (
        <>
            <Head title="Dashboard" />

            <div className="mx-auto w-full max-w-7xl space-y-6 p-4 md:p-6">
                {tab === 'my-time' && (
                    <DashboardTabs
                        set={canAdminister ? 'admin' : 'manager'}
                        current="my-time"
                    />
                )}

                <div className="flex flex-wrap items-end justify-between gap-4"></div>

                <div className="space-y-5" data-test="quick-add">
                    <TimeEntryPanel
                        {...panel}
                        shortcuts={me.shortcuts}
                        repeat={me.repeat}
                        person={person}
                        returnTo="dashboard"
                        navigate={(date) =>
                            router.get(
                                dashboard.url({ query: { date } }),
                                {},
                                { preserveState: true, preserveScroll: true },
                            )
                        }
                    />
                </div>

                <div
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    data-test="stats"
                >
                    <Stat label="Today" value={duration(totals.today)} />
                    <Stat label="This week" value={duration(totals.week)} />
                    <Stat
                        label={monthLabel}
                        value={duration(totals.month)}
                        hint={`of ${duration(me.progress.expectedMinutes)} expected so far`}
                    />
                    <Stat
                        label="Billable"
                        value={
                            totals.billablePercent === null
                                ? '–'
                                : `${totals.billablePercent}%`
                        }
                        hint={`of ${monthLabel}`}
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-5">
                    <div className="space-y-4 lg:col-span-3">
                        <section className="rounded-lg border bg-card shadow-xs">
                            <header className="border-b px-4 py-3">
                                <h2 className="font-semibold">
                                    Projects in {monthLabel}
                                </h2>
                            </header>
                            <ul
                                className="space-y-3 p-4"
                                data-test="by-project"
                            >
                                {byProject.map((project) => (
                                    <li key={project.name} className="text-sm">
                                        <div className="mb-1 flex justify-between gap-2">
                                            <span className="truncate font-medium">
                                                {project.name}
                                            </span>
                                            <span className="tabular-nums">
                                                {duration(project.minutes)}
                                            </span>
                                        </div>
                                        <div className="h-2 rounded-full bg-muted">
                                            <div
                                                className="h-2 rounded-full bg-primary"
                                                style={{
                                                    width: `${(project.minutes / topProject) * 100}%`,
                                                }}
                                            />
                                        </div>
                                    </li>
                                ))}
                                {byProject.length === 0 && (
                                    <li className="text-sm text-muted-foreground">
                                        Nothing logged this month.
                                    </li>
                                )}
                            </ul>
                        </section>
                        <ChangesByOthers changes={me.changesByOthers} />
                    </div>

                    <div className="space-y-4 lg:col-span-2">
                        <ThisMonthCard
                            me={me}
                            monthLabel={monthLabel}
                            previousMonth={previousMonth}
                        />
                        <section className="rounded-lg border bg-card shadow-xs">
                            <header className="border-b px-4 py-3">
                                <h2 className="font-semibold">
                                    Needs attention
                                </h2>
                            </header>
                            <ul
                                className="divide-y text-sm"
                                data-test="attention"
                            >
                                {missingDays.count > 0 &&
                                    missingDays.latest && (
                                        <li className="flex items-start gap-3 px-4 py-3">
                                            <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                            <div>
                                                {missingDays.count} weekday
                                                {missingDays.count === 1
                                                    ? ''
                                                    : 's'}{' '}
                                                without time in the last two
                                                weeks.{' '}
                                                <Link
                                                    href={timesheet.url({
                                                        query: {
                                                            date: missingDays.latest,
                                                        },
                                                    })}
                                                    className="text-primary underline-offset-4 hover:underline"
                                                >
                                                    Fill in the latest
                                                </Link>
                                            </div>
                                        </li>
                                    )}
                                {nothingToDo && (
                                    <li className="flex items-start gap-3 px-4 py-3">
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                        <div>You are all caught up.</div>
                                    </li>
                                )}
                            </ul>
                        </section>
                    </div>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
