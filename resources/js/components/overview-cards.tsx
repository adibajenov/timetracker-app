import { Link } from '@inertiajs/react';
import {
    Card,
    ChartLegend,
    CheckMark,
    DonutChart,
    hours,
    PendingMark,
} from '@/components/overview-parts';
import type { Split } from '@/components/overview-parts';
import {
    index as monthApproval,
    show as reviewMonth,
} from '@/routes/month-approval';

const CHART_COLORS = [
    'oklch(0.38 0.14 255)',
    'oklch(0.46 0.16 253)',
    'oklch(0.54 0.17 251)',
    'oklch(0.62 0.16 249)',
    'oklch(0.70 0.13 247)',
    'oklch(0.77 0.10 245)',
    'oklch(0.84 0.07 243)',
    'oklch(0.90 0.04 241)',
];

const percentOf = (minutes: number, total: number): string =>
    total === 0 ? '0%' : `${Math.round((minutes / total) * 100)}%`;

/** Hours per activity as a donut chart with a legend (the eight biggest plus Other). */
export function ActivitiesCard({
    activities,
}: {
    activities: (Split & { id: number; name: string })[];
}) {
    const total = activities.reduce(
        (sum, activity) => sum + activity.minutes,
        0,
    );
    const shown = activities.slice(0, CHART_COLORS.length);
    const otherMinutes = activities
        .slice(CHART_COLORS.length)
        .reduce((sum, activity) => sum + activity.minutes, 0);
    const slices = [
        ...shown.map((activity, index) => ({
            label: activity.name,
            minutes: activity.minutes,
            color: CHART_COLORS[index],
        })),
        ...(otherMinutes > 0
            ? [
                  {
                      label: 'Other',
                      minutes: otherMinutes,
                      color: 'var(--muted-foreground)',
                  },
              ]
            : []),
    ];

    return (
        <Card title={`Activities · ${hours(total)} h`}>
            <div
                className="flex flex-col items-center gap-4 p-4"
                data-test="activities"
            >
                {slices.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Nothing logged this month.
                    </p>
                ) : (
                    <>
                        <DonutChart
                            label={`Hours by activity: ${slices
                                .map(
                                    (slice) =>
                                        `${slice.label} ${percentOf(slice.minutes, total)}`,
                                )
                                .join(', ')}`}
                            centre={{
                                value: `${hours(total)} h`,
                                caption: 'Total',
                            }}
                            segments={slices.map((slice) => ({
                                label: slice.label,
                                value: slice.minutes,
                                color: slice.color,
                            }))}
                        />
                        <ChartLegend
                            items={slices.map((slice) => ({
                                label: slice.label,
                                color: slice.color,
                                value: `${hours(slice.minutes)} h`,
                                share: percentOf(slice.minutes, total),
                            }))}
                        />
                    </>
                )}
            </div>
        </Card>
    );
}

export type ApprovalData = {
    month: string;
    label: string;
    approved: number;
    total: number;
    waiting: number;
    people: { id: number; name: string; approved: boolean }[];
};

/** Month approval progress and the people (waiting first), each linking to their review. */
export function ApprovalCard({ approval }: { approval: ApprovalData }) {
    const percent =
        approval.total === 0 ? 0 : (approval.approved / approval.total) * 100;

    return (
        <Card title={`Month approval · ${approval.label}`}>
            <div className="space-y-3 p-4 text-sm" data-test="approval">
                <div className="flex justify-between gap-2">
                    <span>
                        {approval.approved} of {approval.total} approved
                    </span>
                    <Link
                        href={monthApproval()}
                        className="text-primary underline-offset-4 hover:underline"
                    >
                        Month approval
                    </Link>
                </div>
                <div className="h-2 rounded-full bg-muted">
                    <div
                        className="h-2 rounded-full bg-positive"
                        style={{ width: `${percent}%` }}
                    />
                </div>
                {approval.people.length > 0 && (
                    <ul className="space-y-1.5">
                        {approval.people.map((person) => (
                            <li
                                key={person.id}
                                className="flex items-center gap-2"
                                data-approved={person.approved}
                            >
                                {person.approved ? (
                                    <CheckMark label="Approved" />
                                ) : (
                                    <PendingMark label="Waiting for approval" />
                                )}
                                <Link
                                    href={reviewMonth({
                                        person: person.id,
                                        month: approval.month,
                                    })}
                                    className={`truncate hover:underline ${person.approved ? 'text-positive' : 'text-muted-foreground'}`}
                                >
                                    {person.name}
                                </Link>
                            </li>
                        ))}
                        {approval.total > approval.people.length && (
                            <li className="text-muted-foreground">
                                and {approval.total - approval.people.length}{' '}
                                more
                            </li>
                        )}
                    </ul>
                )}
            </div>
        </Card>
    );
}

/** Hours per month for the last six months, with the billable share above each bar. */
export function TrendCard({
    trend,
    current,
    className = '',
}: {
    trend: {
        month: string;
        label: string;
        minutes: number;
        billablePercent: number | null;
    }[];
    current: string;
    className?: string;
}) {
    const top = Math.max(...trend.map((point) => point.minutes), 1);

    return (
        <Card title="Last 6 months" className={className}>
            <div className="flex h-40 items-end gap-3 p-4" data-test="trend">
                {trend.map((point) => (
                    <div
                        key={point.month}
                        className="flex h-full flex-1 flex-col items-center justify-end gap-1 text-xs"
                    >
                        <span className="text-muted-foreground tabular-nums">
                            {point.billablePercent === null
                                ? '–'
                                : `${point.billablePercent}%`}
                        </span>
                        <div
                            className={`w-full rounded-t ${point.month === current ? 'bg-primary' : 'bg-primary/40'}`}
                            style={{
                                height: `${(point.minutes / top) * 70}%`,
                                minHeight: point.minutes > 0 ? 4 : 0,
                            }}
                            title={`${hours(point.minutes)} h`}
                        />
                        <span>{point.label}</span>
                    </div>
                ))}
            </div>
            <p className="border-t px-4 py-2 text-xs text-muted-foreground">
                Bar height = hours; percentage = billable share.
            </p>
        </Card>
    );
}
