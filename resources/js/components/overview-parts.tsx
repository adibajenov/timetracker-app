import { Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CheckCircle2, Circle, Minus } from 'lucide-react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';
import { index as missingTimePage } from '@/routes/missing-time';

export type Split = { minutes: number; billableMinutes: number };

/** A change against a previous period, shown with an arrow and a coloured sign. */
export type Change = {
    difference: number;
    unit: string;
    compareTo: string;
    /** Green when the figure went up (the default); set false where more is worse. */
    higherIsBetter?: boolean;
};

export function changeBetween(
    current: number | null,
    previous: number | null,
    unit: string,
    compareTo: string,
    higherIsBetter = true,
): Change | undefined {
    if (current === null || previous === null) {
        return undefined;
    }

    return { difference: current - previous, unit, compareTo, higherIsBetter };
}

export const hours = (minutes: number): string =>
    (minutes / 60).toLocaleString('en-GB', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

export function Card({
    title,
    children,
    className = '',
}: {
    title: string;
    children: React.ReactNode;
    className?: string;
}) {
    return (
        <section className={`rounded-lg border bg-card shadow-xs ${className}`}>
            <header className="border-b px-4 py-3">
                <h2 className="font-semibold">{title}</h2>
            </header>
            {children}
        </section>
    );
}

function ChangeLine({ change }: { change: Change }) {
    const rounded = Math.round(change.difference * 10) / 10;
    const direction = rounded === 0 ? 'flat' : rounded > 0 ? 'up' : 'down';
    const good =
        direction === 'flat'
            ? null
            : (direction === 'up') === (change.higherIsBetter ?? true);
    const Icon =
        direction === 'up' ? ArrowUp : direction === 'down' ? ArrowDown : Minus;
    const sign = rounded > 0 ? '+' : rounded < 0 ? '−' : '';

    return (
        <div className="mt-1 flex flex-wrap items-center gap-x-1.5 text-xs">
            <span
                className={cn(
                    'inline-flex items-center gap-0.5 font-semibold tabular-nums',
                    good === null
                        ? 'text-muted-foreground'
                        : good
                          ? 'text-positive'
                          : 'text-negative',
                )}
                data-test="change"
            >
                <Icon className="size-3.5" aria-hidden />
                {sign}
                {Math.abs(rounded).toLocaleString('en-GB', {
                    maximumFractionDigits: 1,
                })}
                {change.unit}
            </span>
            <span className="text-muted-foreground">{change.compareTo}</span>
        </div>
    );
}

/** A small ring showing a percentage. */
function Ring({ percent }: { percent: number }) {
    const radius = 20;
    const circumference = 2 * Math.PI * radius;
    const value = Math.min(Math.max(percent, 0), 100);

    return (
        <svg
            viewBox="0 0 48 48"
            className="size-12 shrink-0"
            role="img"
            aria-label={`${percent}%`}
        >
            <circle
                cx="24"
                cy="24"
                r={radius}
                fill="none"
                strokeWidth="6"
                className="stroke-muted"
            />
            <circle
                cx="24"
                cy="24"
                r={radius}
                fill="none"
                strokeWidth="6"
                strokeLinecap="round"
                stroke="var(--chart-1)"
                strokeDasharray={`${(circumference * value) / 100} ${circumference}`}
                transform="rotate(-90 24 24)"
            />
        </svg>
    );
}

export function Stat({
    label,
    value,
    hint,
    change,
    ring,
}: {
    label: string;
    value: string;
    hint?: string;
    change?: Change;
    /** Percentage (0 to 100) drawn as a ring next to the value. */
    ring?: number | null;
}) {
    return (
        <div className="flex items-center gap-3 rounded-lg border bg-card p-4 shadow-xs">
            {ring !== undefined && ring !== null && <Ring percent={ring} />}
            <div className="min-w-0">
                <div className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                    {label}
                </div>
                <div className="mt-1 text-2xl font-bold tracking-tight tabular-nums">
                    {value}
                </div>
                {change && <ChangeLine change={change} />}
                {hint && (
                    <div className="mt-0.5 text-xs text-muted-foreground">
                        {hint}
                    </div>
                )}
            </div>
        </div>
    );
}

export function delta(
    current: number | null,
    previous: number | null,
    unit: string,
) {
    if (current === null || previous === null) {
        return undefined;
    }

    const difference = current - previous;

    return `${difference >= 0 ? '+' : '−'}${Math.abs(difference).toLocaleString('en-GB', { maximumFractionDigits: 1 })}${unit} vs previous month`;
}

/** A bar split into billable and non-billable time. */
export function SplitBar({
    minutes,
    billableMinutes,
    max,
    track = true,
}: Split & { max: number; track?: boolean }) {
    const width = max === 0 ? 0 : (minutes / max) * 100;
    const billable = minutes === 0 ? 0 : (billableMinutes / minutes) * 100;

    return (
        <div className={`h-2 rounded-full ${track ? 'bg-muted' : ''}`}>
            <div
                className="flex h-2 overflow-hidden rounded-full"
                style={{ width: `${width}%` }}
            >
                <div className="bg-primary" style={{ width: `${billable}%` }} />
                <div className="flex-1 bg-primary/30" />
            </div>
        </div>
    );
}

export type DonutSegment = { label: string; value: number; color: string };

/** A donut chart drawn in SVG; the legend next to it carries the exact figures. */
export function DonutChart({
    segments,
    centre,
    label,
}: {
    segments: DonutSegment[];
    centre: { value: string; caption: string };
    label: string;
}) {
    const total = segments.reduce((sum, segment) => sum + segment.value, 0);
    const radius = 42;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;

    return (
        <svg
            viewBox="0 0 120 120"
            className="size-44 shrink-0"
            role="img"
            aria-label={label}
        >
            <circle
                cx="60"
                cy="60"
                r={radius}
                fill="none"
                strokeWidth="18"
                className="stroke-muted"
            />
            {total > 0 &&
                segments.map((segment) => {
                    const length = (segment.value / total) * circumference;
                    const start = offset;

                    offset += length;

                    return (
                        <circle
                            key={segment.label}
                            cx="60"
                            cy="60"
                            r={radius}
                            fill="none"
                            strokeWidth="18"
                            stroke={segment.color}
                            strokeDasharray={`${Math.max(length - 1, 0)} ${circumference}`}
                            strokeDashoffset={-start}
                            transform="rotate(-90 60 60)"
                        >
                            <title>{segment.label}</title>
                        </circle>
                    );
                })}
            <text
                x="60"
                y="58"
                textAnchor="middle"
                className="fill-foreground text-[13px] font-bold"
            >
                {centre.value}
            </text>
            <text
                x="60"
                y="72"
                textAnchor="middle"
                className="fill-muted-foreground text-[8px]"
            >
                {centre.caption}
            </text>
        </svg>
    );
}

/** Colour chip, name and figures for each segment of a chart. */
export function ChartLegend({
    items,
}: {
    items: { label: string; color: string; value: string; share: string }[];
}) {
    return (
        <ul className="min-w-0 flex-1 space-y-1.5 text-sm">
            {items.map((item) => (
                <li
                    key={item.label}
                    className="flex items-center gap-2"
                    data-test="legend-item"
                >
                    <span
                        className="size-2.5 shrink-0 rounded-sm"
                        style={{ backgroundColor: item.color }}
                        aria-hidden
                    />
                    <span className="min-w-0 flex-1 truncate">
                        {item.label}
                    </span>
                    <span className="tabular-nums">{item.value}</span>
                    <span className="w-10 text-right text-muted-foreground tabular-nums">
                        {item.share}
                    </span>
                </li>
            ))}
        </ul>
    );
}

/** The green check used for something that is in order or done. */
export function CheckMark({ label }: { label: string }) {
    return (
        <CheckCircle2
            className="size-4 shrink-0 text-positive"
            aria-label={label}
            role="img"
        />
    );
}

/** The empty circle used for something still to do. */
export function PendingMark({ label }: { label: string }) {
    return (
        <Circle
            className="size-4 shrink-0 text-muted-foreground"
            aria-label={label}
            role="img"
        />
    );
}

export type MissingPerson = {
    id: number;
    name: string;
    days: number;
    firstDate: string;
};

/**
 * The names (with their missing weekdays) in "Needs attention", each linking to where the
 * person's time can be looked at, and a link to the Missing time page.
 */
export function MissingTimeNames({
    people,
    href,
    limit = 8,
}: {
    people: MissingPerson[];
    href: (person: MissingPerson) => ComponentProps<typeof Link>['href'];
    limit?: number;
}) {
    return (
        <>
            {people.slice(0, limit).map((person, index) => (
                <span key={person.id}>
                    {index > 0 && ', '}
                    <Link
                        href={href(person)}
                        className="underline-offset-4 hover:underline"
                    >
                        {person.name}
                    </Link>{' '}
                    ({person.days})
                </span>
            ))}
            {people.length > limit && ` and ${people.length - limit} more`}
            {' · '}
            <Link
                href={missingTimePage()}
                className="text-primary underline-offset-4 hover:underline"
            >
                View all
            </Link>
        </>
    );
}
