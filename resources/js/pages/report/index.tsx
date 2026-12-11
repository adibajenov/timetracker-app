import { Head, Link } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { cn } from '@/lib/utils';
import { index } from '@/routes/report';

type Filters = {
    preset: string;
    from: string;
    to: string;
    group: string;
    period: string;
    person: string;
    project: string;
    sub_project: string;
    activity: string;
    billing: string;
    approval: string;
    rollup: boolean;
    view: 'table' | 'calendar';
    details: boolean;
};

type Totals = { billable: number; nonBillable: number; total: number };
type Group = Totals & {
    key: string;
    label: string;
    badge: string | null;
};
type Row = {
    id: number;
    date: string;
    person: string;
    project: string;
    subProject: string | null;
    activity: string;
    billable: boolean;
    approved: boolean;
    minutes: number;
    notes: string | null;
};
type Details = {
    rows: Row[];
    from: number;
    to: number;
    total: number;
    previousUrl: string | null;
    nextUrl: string | null;
};
type Day = {
    date: string;
    day: number;
    inMonth: boolean;
    inRange: boolean;
    total: number;
    billable: number;
};

type Props = {
    filters: Filters;
    rangeLabel: string;
    previous: { from: string; to: string };
    next: { from: string; to: string };
    options: {
        people: { id: number; name: string }[];
        projects: { id: number; name: string; inactive: boolean }[];
        subProjects: { id: number; name: string }[];
        activities: { id: number; name: string }[];
    };
    summary: {
        total: number;
        billable: number;
        nonBillable: number;
        entries: number;
    };
    canFilterByPerson: boolean;
    groups?: Group[];
    details?: Details | null;
    calendar?: {
        label: string;
        month: string;
        weeks: Day[][];
        total: number;
        billable: number;
        previous: string | null;
        next: string | null;
        selected: string | null;
    };
};

/** Reports show decimal hours with two decimals: 1 h 30 min is 1.50. */
const hours = (minutes: number): string => (minutes / 60).toFixed(2);

const percent = (part: number, total: number): string =>
    total === 0 ? '–' : `${((part / total) * 100).toFixed(1)}% of total`;

const presets = [
    { value: 'week', label: 'This week' },
    { value: 'month', label: 'This month' },
    { value: 'quarter', label: 'This quarter' },
    { value: 'year', label: 'This year' },
    { value: 'custom', label: 'Custom' },
];

const groupLabels: Record<string, string> = {
    period: 'Period',
    resource: 'Resource',
    project: 'Project',
    sub_project: 'Sub-project',
    activity: 'Activity',
};

/** The query string for a link that keeps every filter and changes only what is given. */
const link = (
    filters: Filters,
    changes: Record<string, string | number | boolean | null>,
): string => {
    const base: Record<string, string | number | boolean | null> = {
        preset: filters.preset,
        from: filters.from,
        to: filters.to,
        group: filters.group,
        period: filters.period,
        person: filters.person,
        project: filters.project,
        sub_project: filters.sub_project,
        activity: filters.activity,
        billing: filters.billing,
        approval: filters.approval,
        rollup: filters.rollup ? 1 : null,
        view: filters.view,
        details: filters.details ? 1 : null,
    };
    const query = Object.fromEntries(
        Object.entries({ ...base, ...changes }).filter(
            ([, value]) => value !== '' && value !== null && value !== false,
        ),
    );

    return index.url({ query });
};

function Stat({
    label,
    value,
    hint,
}: {
    label: string;
    value: string;
    hint: string;
}) {
    return (
        <div className="rounded-lg border bg-card p-4 shadow-xs">
            <div className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                {label}
            </div>
            <div className="mt-1 text-2xl font-bold tracking-tight tabular-nums">
                {value}
            </div>
            <div className="mt-0.5 text-xs text-muted-foreground">{hint}</div>
        </div>
    );
}

function Tabs({
    items,
}: {
    items: { label: string; href: string; active: boolean }[];
}) {
    return (
        <div className="flex rounded-md border bg-card p-0.5">
            {items.map((item) => (
                <Link
                    key={item.label}
                    href={item.href}
                    preserveScroll
                    aria-current={item.active ? 'page' : undefined}
                    className={cn(
                        'rounded px-3 py-1 text-sm font-medium',
                        item.active
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {item.label}
                </Link>
            ))}
        </div>
    );
}

function DetailsTable({ details }: { details: Details }) {
    return (
        <div className="space-y-3" data-test="details">
            <div
                className="max-h-[calc(100vh-6rem)] overflow-auto rounded-lg border"
                data-test="details-scroll"
            >
                <table className="w-full text-sm">
                    <thead className="sticky top-0 z-10 bg-muted text-left text-muted-foreground shadow-sm">
                        <tr>
                            <th className="px-3 py-2 font-medium">Date</th>
                            <th className="px-3 py-2 font-medium">Person</th>
                            <th className="px-3 py-2 font-medium">Project</th>
                            <th className="px-3 py-2 font-medium">
                                Sub-project
                            </th>
                            <th className="px-3 py-2 font-medium">Activity</th>
                            <th className="px-3 py-2 font-medium">Billing</th>
                            <th className="px-3 py-2 font-medium">Approval</th>
                            <th className="px-3 py-2 text-right font-medium">
                                Hours
                            </th>
                            <th className="px-3 py-2 font-medium">Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        {details.rows.map((row) => (
                            <tr key={row.id} className="border-t align-top">
                                <td className="px-3 py-2 whitespace-nowrap">
                                    {row.date}
                                </td>
                                <td className="px-3 py-2">{row.person}</td>
                                <td className="px-3 py-2">{row.project}</td>
                                <td className="px-3 py-2">
                                    {row.subProject ?? '–'}
                                </td>
                                <td className="px-3 py-2">{row.activity}</td>
                                <td className="px-3 py-2">
                                    <Badge
                                        variant={
                                            row.billable ? 'default' : 'outline'
                                        }
                                    >
                                        {row.billable
                                            ? 'Billable'
                                            : 'Non-billable'}
                                    </Badge>
                                </td>
                                <td className="px-3 py-2">
                                    <Badge
                                        variant={
                                            row.approved ? 'default' : 'outline'
                                        }
                                    >
                                        {row.approved
                                            ? 'Approved'
                                            : 'Not approved'}
                                    </Badge>
                                </td>
                                <td className="px-3 py-2 text-right tabular-nums">
                                    {hours(row.minutes)}
                                </td>
                                <td className="px-3 py-2">{row.notes}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="flex items-center justify-between text-sm text-muted-foreground">
                <span>
                    {details.total === 0
                        ? 'No entries'
                        : `Showing ${details.from}–${details.to} of ${details.total}`}
                </span>
                <div className="flex gap-2">
                    {details.previousUrl && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={details.previousUrl} preserveScroll>
                                Previous
                            </Link>
                        </Button>
                    )}
                    {details.nextUrl && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={details.nextUrl} preserveScroll>
                                Next
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
        </div>
    );
}

function GroupedTable({
    groups,
    filters,
    summary,
}: {
    groups: Group[];
    filters: Filters;
    summary: Props['summary'];
}) {
    const heading = groupLabels[filters.group];

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm" data-test="grouped">
                <thead className="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th className="px-4 py-2 font-medium">{heading}</th>
                        <th className="px-4 py-2 text-right font-medium">
                            Billable (h)
                        </th>
                        <th className="px-4 py-2 text-right font-medium">
                            Non-billable (h)
                        </th>
                        <th className="px-4 py-2 text-right font-medium">
                            Total (h)
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {groups.map((group) => (
                        <GroupRow key={group.key} group={group} />
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t bg-muted/30 font-semibold">
                        <td className="px-4 py-2">Total</td>
                        <td className="px-4 py-2 text-right tabular-nums">
                            {hours(summary.billable)}
                        </td>
                        <td className="px-4 py-2 text-right tabular-nums">
                            {hours(summary.nonBillable)}
                        </td>
                        <td className="px-4 py-2 text-right tabular-nums">
                            {hours(summary.total)}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}

function GroupRow({ group }: { group: Group }) {
    return (
        <tr className="border-t font-medium">
            <td className="px-4 py-2">
                <span className="flex items-center gap-2">
                    {group.label}
                    {group.badge && (
                        <Badge variant="secondary">{group.badge}</Badge>
                    )}
                </span>
            </td>
            <td className="px-4 py-2 text-right tabular-nums">
                {hours(group.billable)}
            </td>
            <td className="px-4 py-2 text-right tabular-nums">
                {hours(group.nonBillable)}
            </td>
            <td className="px-4 py-2 text-right tabular-nums">
                {hours(group.total)}
            </td>
        </tr>
    );
}

function CalendarView({
    calendar,
    filters,
    details,
}: {
    calendar: NonNullable<Props['calendar']>;
    filters: Filters;
    details: Details | null | undefined;
}) {
    return (
        <div className="space-y-4">
            <section className="rounded-lg border bg-card p-4 shadow-xs">
                <header className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">{calendar.label}</h2>
                    <div className="flex items-center gap-3 text-sm">
                        <span className="text-muted-foreground">
                            Month total{' '}
                            <b className="text-foreground">
                                {hours(calendar.total)} h
                            </b>{' '}
                            ({hours(calendar.billable)} billable,{' '}
                            {hours(calendar.total - calendar.billable)}{' '}
                            non-billable)
                        </span>
                        <div className="flex gap-1">
                            {calendar.previous ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    size="icon"
                                    aria-label="Previous month"
                                >
                                    <Link
                                        href={link(filters, {
                                            day: calendar.previous,
                                        })}
                                        preserveScroll
                                    >
                                        <ChevronLeft />
                                    </Link>
                                </Button>
                            ) : (
                                <Button
                                    variant="outline"
                                    size="icon"
                                    disabled
                                    aria-label="Previous month"
                                >
                                    <ChevronLeft />
                                </Button>
                            )}
                            {calendar.next ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    size="icon"
                                    aria-label="Next month"
                                >
                                    <Link
                                        href={link(filters, {
                                            day: calendar.next,
                                        })}
                                        preserveScroll
                                    >
                                        <ChevronRight />
                                    </Link>
                                </Button>
                            ) : (
                                <Button
                                    variant="outline"
                                    size="icon"
                                    disabled
                                    aria-label="Next month"
                                >
                                    <ChevronRight />
                                </Button>
                            )}
                        </div>
                    </div>
                </header>

                <div className="grid grid-cols-7 gap-1.5 text-center text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                    {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(
                        (name) => (
                            <div key={name} className="pb-1">
                                {name}
                            </div>
                        ),
                    )}
                </div>
                <div className="grid grid-cols-7 gap-1.5" data-test="calendar">
                    {calendar.weeks.flat().map((day) =>
                        day.inRange ? (
                            <Link
                                key={day.date}
                                href={link(filters, { day: day.date })}
                                preserveScroll
                                aria-label={day.date}
                                aria-current={
                                    day.date === calendar.selected
                                        ? 'date'
                                        : undefined
                                }
                                className={cn(
                                    'flex min-h-20 flex-col items-start rounded-lg border bg-card p-2 text-sm transition-colors hover:border-primary/50 hover:bg-primary/5',
                                    day.date === calendar.selected &&
                                        'border-primary bg-primary/10 ring-2 ring-primary/30',
                                )}
                            >
                                <span className="text-xs">{day.day}</span>
                                {day.total > 0 && (
                                    <span className="mt-auto">
                                        <span className="block font-semibold tabular-nums">
                                            {hours(day.total)}
                                        </span>
                                        <span className="block text-[11px] text-muted-foreground">
                                            {hours(day.billable)} /{' '}
                                            {hours(day.total - day.billable)}
                                        </span>
                                    </span>
                                )}
                            </Link>
                        ) : (
                            <div
                                key={day.date}
                                className="min-h-20 rounded-lg border border-transparent p-2 text-xs text-muted-foreground/40"
                            >
                                {day.inMonth ? day.day : ''}
                            </div>
                        ),
                    )}
                </div>
                <p className="mt-3 text-xs text-muted-foreground">
                    Hours per day, with the billable and non-billable split
                    below. Click a day to see its entries.
                </p>
            </section>

            {details ? (
                <DetailsTable details={details} />
            ) : (
                <p className="text-sm text-muted-foreground">
                    Select a day to see the entries behind it.
                </p>
            )}
        </div>
    );
}

export default function Report({
    filters,
    rangeLabel,
    previous,
    next,
    options,
    summary,
    canFilterByPerson,
    groups,
    details,
    calendar,
}: Props) {
    const [preset, setPreset] = useState(filters.preset);
    const [group, setGroup] = useState(filters.group);
    const hasFilters =
        filters.person !== '' ||
        filters.project !== '' ||
        filters.sub_project !== '' ||
        filters.activity !== '' ||
        filters.billing !== 'all' ||
        filters.approval !== 'all' ||
        filters.rollup;
    const resetUrl = index.url({
        query: {
            preset: filters.preset,
            from: filters.from,
            to: filters.to,
            view: filters.view,
        },
    });

    return (
        <>
            <Head title="Report" />

            <div className="mx-auto w-full max-w-6xl space-y-5 p-4 md:p-6">
                <h1 className="text-2xl font-bold tracking-tight">Report</h1>

                <form
                    method="get"
                    action={index.url()}
                    className="space-y-4 rounded-lg border bg-card p-4 shadow-xs"
                    data-test="filters"
                >
                    <input type="hidden" name="view" value={filters.view} />
                    <input
                        type="hidden"
                        name="details"
                        value={filters.details ? '1' : '0'}
                    />
                    <input type="hidden" name="preset" value={preset} />

                    <div className="flex flex-wrap items-end gap-3">
                        <div>
                            <div className="mb-1 text-sm font-semibold text-muted-foreground">
                                Period
                            </div>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-44 justify-between"
                                        data-test="period-preset"
                                    >
                                        {presets.find(
                                            (item) => item.value === preset,
                                        )?.label ?? 'This month'}
                                        <ChevronDown />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="start"
                                    className="w-44"
                                >
                                    {presets
                                        .filter(
                                            (item) => item.value !== 'custom',
                                        )
                                        .map((item) => (
                                            <DropdownMenuItem
                                                key={item.value}
                                                asChild
                                            >
                                                <Link
                                                    href={link(filters, {
                                                        preset: item.value,
                                                        from: null,
                                                        to: null,
                                                        day: null,
                                                    })}
                                                    className={cn(
                                                        item.value ===
                                                            filters.preset &&
                                                            'font-semibold',
                                                    )}
                                                >
                                                    {item.label}
                                                </Link>
                                            </DropdownMenuItem>
                                        ))}
                                    <DropdownMenuItem
                                        onSelect={() => setPreset('custom')}
                                    >
                                        Custom
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                        <div className="flex gap-1">
                            <Button
                                asChild
                                variant="outline"
                                size="icon"
                                aria-label="Previous period"
                            >
                                <Link
                                    href={link(filters, {
                                        from: previous.from,
                                        to: previous.to,
                                        day: null,
                                    })}
                                >
                                    <ChevronLeft />
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                size="icon"
                                aria-label="Next period"
                            >
                                <Link
                                    href={link(filters, {
                                        from: next.from,
                                        to: next.to,
                                        day: null,
                                    })}
                                >
                                    <ChevronRight />
                                </Link>
                            </Button>
                        </div>
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            From
                            <Input
                                type="date"
                                name="from"
                                defaultValue={filters.from}
                                onChange={() => setPreset('custom')}
                                className="w-40"
                            />
                        </label>
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            To
                            <Input
                                type="date"
                                name="to"
                                defaultValue={filters.to}
                                onChange={() => setPreset('custom')}
                                className="w-40"
                            />
                        </label>
                    </div>

                    <div className="flex flex-wrap items-end gap-3">
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            Group by
                            <NativeSelect
                                name="group"
                                defaultValue={filters.group}
                                onChange={(event) =>
                                    setGroup(event.target.value)
                                }
                                className="w-40"
                            >
                                {Object.entries(groupLabels).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </NativeSelect>
                        </label>
                        {group === 'period' && (
                            <label className="grid gap-1 text-sm text-muted-foreground">
                                Period by
                                <NativeSelect
                                    name="period"
                                    defaultValue={filters.period}
                                    className="w-28"
                                    data-test="period-by"
                                >
                                    <option value="day">Day</option>
                                    <option value="week">Week</option>
                                    <option value="month">Month</option>
                                </NativeSelect>
                            </label>
                        )}
                        {canFilterByPerson && (
                            <label className="grid gap-1 text-sm text-muted-foreground">
                                Person
                                <NativeSelect
                                    name="person"
                                    defaultValue={filters.person}
                                    className="w-44"
                                >
                                    <option value="">All people</option>
                                    {options.people.map((person) => (
                                        <option
                                            key={person.id}
                                            value={person.id}
                                        >
                                            {person.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </label>
                        )}
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            Project
                            <NativeSelect
                                name="project"
                                defaultValue={filters.project}
                                className="w-44"
                            >
                                <option value="">All projects</option>
                                {options.projects.map((project) => (
                                    <option key={project.id} value={project.id}>
                                        {project.name}
                                        {project.inactive ? ' (inactive)' : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                        {options.subProjects.length > 0 && (
                            <label className="grid gap-1 text-sm text-muted-foreground">
                                Sub-project
                                <NativeSelect
                                    name="sub_project"
                                    defaultValue={filters.sub_project}
                                    className="w-44"
                                >
                                    <option value="">All sub-projects</option>
                                    {options.subProjects.map((sub) => (
                                        <option key={sub.id} value={sub.id}>
                                            {sub.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </label>
                        )}
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            Activity
                            <NativeSelect
                                name="activity"
                                defaultValue={filters.activity}
                                className="w-44"
                            >
                                <option value="">All activities</option>
                                {options.activities.map((activity) => (
                                    <option
                                        key={activity.id}
                                        value={activity.id}
                                    >
                                        {activity.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            Billing
                            <NativeSelect
                                name="billing"
                                defaultValue={filters.billing}
                                className="w-36"
                            >
                                <option value="all">All</option>
                                <option value="billable">Billable</option>
                                <option value="non_billable">
                                    Non-billable
                                </option>
                            </NativeSelect>
                        </label>
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            Approval status
                            <NativeSelect
                                name="approval"
                                defaultValue={filters.approval}
                                className="w-40"
                            >
                                <option value="all">All</option>
                                <option value="approved">Approved</option>
                                <option value="not_approved">
                                    Not approved
                                </option>
                            </NativeSelect>
                        </label>
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            Sub-projects
                            <NativeSelect
                                name="rollup"
                                defaultValue={filters.rollup ? '1' : '0'}
                                className="w-56"
                            >
                                <option value="0">Show separately</option>
                                <option value="1">
                                    Roll up under the parent project
                                </option>
                            </NativeSelect>
                        </label>
                        <Button type="submit" data-test="apply-filters">
                            Apply
                        </Button>
                        {hasFilters && (
                            <Link
                                href={resetUrl}
                                className="py-2 text-sm text-muted-foreground underline"
                            >
                                Reset filters
                            </Link>
                        )}
                    </div>
                </form>

                <div className="grid gap-3 sm:grid-cols-3" data-test="summary">
                    <Stat
                        label="Total hours"
                        value={hours(summary.total)}
                        hint={`${summary.entries} ${summary.entries === 1 ? 'entry' : 'entries'} found`}
                    />
                    <Stat
                        label="Billable hours"
                        value={hours(summary.billable)}
                        hint={percent(summary.billable, summary.total)}
                    />
                    <Stat
                        label="Non-billable hours"
                        value={hours(summary.nonBillable)}
                        hint={percent(summary.nonBillable, summary.total)}
                    />
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <Tabs
                        items={[
                            {
                                label: 'Table',
                                href: link(filters, { view: 'table' }),
                                active: filters.view === 'table',
                            },
                            {
                                label: 'Calendar',
                                href: link(filters, {
                                    view: 'calendar',
                                    details: null,
                                }),
                                active: filters.view === 'calendar',
                            },
                        ]}
                    />
                    {filters.view === 'table' && (
                        <Tabs
                            items={[
                                {
                                    label: 'Grouped',
                                    href: link(filters, { details: null }),
                                    active: !filters.details,
                                },
                                {
                                    label: 'Details',
                                    href: link(filters, { details: 1 }),
                                    active: filters.details,
                                },
                            ]}
                        />
                    )}
                    <span className="ml-auto text-sm text-muted-foreground">
                        {rangeLabel}
                    </span>
                </div>

                {summary.entries === 0 ? (
                    <div
                        className="rounded-lg border bg-card px-4 py-12 text-center shadow-xs"
                        data-test="empty"
                    >
                        <p className="font-medium">
                            No time found for these filters
                        </p>
                        <Link
                            href={resetUrl}
                            className="text-sm text-primary underline-offset-4 hover:underline"
                        >
                            Reset filters
                        </Link>
                    </div>
                ) : filters.view === 'calendar' && calendar ? (
                    <CalendarView
                        calendar={calendar}
                        filters={filters}
                        details={details}
                    />
                ) : filters.details && details ? (
                    <DetailsTable details={details} />
                ) : (
                    groups && (
                        <GroupedTable
                            groups={groups}
                            filters={filters}
                            summary={summary}
                        />
                    )
                )}
            </div>
        </>
    );
}

Report.layout = {
    breadcrumbs: [{ title: 'Report', href: index() }],
};
