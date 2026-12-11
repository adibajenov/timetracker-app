import { Form, Head, Link } from '@inertiajs/react';
import MonthApprovalController from '@/actions/App/Http/Controllers/MonthApprovalController';
import ConfirmAction from '@/components/confirm-action';
import PeopleTabs from '@/components/people-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { index } from '@/routes/month-approval';

type Entry = {
    id: number;
    projectLabel: string;
    activity: string;
    minutes: number;
    billable: boolean;
    notes: string | null;
    changed: { by: string; at: string; added: boolean } | null;
};

type Day = {
    date: string;
    label: string;
    isGap: boolean;
    subtotal: number;
    aboveLimit: boolean;
    entries: Entry[];
};

type Props = {
    person: { id: number; name: string };
    month: string;
    monthLabel: string;
    days: Day[];
    total: number;
    byProject: { name: string; minutes: number }[];
    highDailyHours: number;
    version: string;
    approval: { by: string | null; at: string | null; self: boolean } | null;
    isSelf: boolean;
    canApprove: boolean;
    canUnapprove: boolean;
};

const duration = (minutes: number): string =>
    `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

export default function ReviewMonth(props: Props) {
    const {
        person,
        month,
        monthLabel,
        days,
        total,
        byProject,
        highDailyHours,
        version,
        approval,
        isSelf,
        canApprove,
        canUnapprove,
    } = props;

    const actions = (position: string) => (
        <div
            className="flex flex-wrap items-center justify-between gap-3"
            data-test={`actions-${position}`}
        >
            <Link
                href={index.url({ query: { month } })}
                className="text-sm text-muted-foreground underline"
            >
                ← Back to list
            </Link>

            {canApprove && (
                <Dialog>
                    <DialogTrigger asChild>
                        <Button data-test={`approve-button-${position}`}>
                            Approve {monthLabel}
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <Form
                            {...MonthApprovalController.approve.form([
                                person.id,
                                month,
                            ])}
                            transform={(data) => ({ ...data, version })}
                        >
                            {({ processing }) => (
                                <>
                                    <DialogHeader>
                                        <DialogTitle>
                                            Approve {monthLabel} for{' '}
                                            {person.name}?
                                        </DialogTitle>
                                        <DialogDescription>
                                            {isSelf && (
                                                <b className="block">
                                                    You are approving your own
                                                    month.
                                                </b>
                                            )}
                                            {person.name} can no longer add or
                                            edit time in {monthLabel}.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <DialogFooter className="mt-4">
                                        <DialogClose asChild>
                                            <Button
                                                type="button"
                                                variant="secondary"
                                            >
                                                Cancel
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            disabled={processing}
                                            data-test={`confirm-approve-${position}`}
                                        >
                                            Approve
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}

            {canUnapprove && (
                <ConfirmAction
                    label="Un-approve"
                    variant="outline"
                    title={`Un-approve ${monthLabel} for ${person.name}?`}
                    description={`${person.name} can add and edit time in ${monthLabel} again.`}
                    form={MonthApprovalController.unapprove.form([
                        person.id,
                        month,
                    ])}
                    testId={`unapprove-button-${position}`}
                />
            )}
        </div>
    );

    return (
        <>
            <Head title={`${person.name} – ${monthLabel}`} />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <PeopleTabs />

                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-bold tracking-tight">
                        {person.name} – {monthLabel}
                    </h1>
                    {approval ? (
                        <>
                            <Badge>Approved</Badge>
                            {approval.self && (
                                <Badge variant="secondary">Self-approved</Badge>
                            )}
                            <span className="text-sm text-muted-foreground">
                                {approval.by}, {approval.at}
                            </span>
                        </>
                    ) : (
                        <Badge variant="outline">Pending</Badge>
                    )}
                </div>

                <div
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    data-test="summary"
                >
                    <div className="rounded-lg border p-3">
                        <div className="text-xs text-muted-foreground">
                            Month total
                        </div>
                        <div
                            className="text-lg font-semibold"
                            data-test="total"
                        >
                            {duration(total)}
                        </div>
                    </div>
                    {byProject.map((project) => (
                        <div
                            key={project.name}
                            className="rounded-lg border p-3"
                        >
                            <div className="text-xs text-muted-foreground">
                                {project.name}
                            </div>
                            <div className="text-lg font-semibold">
                                {duration(project.minutes)}
                            </div>
                        </div>
                    ))}
                </div>

                {actions('top')}

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm" data-test="entries">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">Date</th>
                                <th className="px-4 py-2 font-medium">
                                    Project / sub-project
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Activity
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Time
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Billing
                                </th>
                                <th className="px-4 py-2 font-medium">Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            {days.map((day) =>
                                day.isGap ? (
                                    <tr
                                        key={day.date}
                                        className="border-t bg-amber-50 dark:bg-amber-700/10"
                                        data-gap
                                    >
                                        <td className="px-4 py-2">
                                            {day.label}
                                        </td>
                                        <td
                                            colSpan={5}
                                            className="px-4 py-2 text-amber-900 dark:text-amber-200"
                                        >
                                            No time logged on a weekday
                                        </td>
                                    </tr>
                                ) : (
                                    <DayRows
                                        key={day.date}
                                        day={day}
                                        limit={highDailyHours}
                                    />
                                ),
                            )}
                            {days.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        Nothing logged in this month.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                        <tfoot>
                            <tr className="border-t font-medium">
                                <td className="px-4 py-2" colSpan={3}>
                                    Month total
                                </td>
                                <td className="px-4 py-2 text-right whitespace-nowrap">
                                    {duration(total)}
                                </td>
                                <td colSpan={2} />
                            </tr>
                        </tfoot>
                    </table>
                </div>

                {actions('bottom')}
            </div>
        </>
    );
}

function DayRows({ day, limit }: { day: Day; limit: number }) {
    return (
        <>
            {day.entries.map((entry, position) => (
                <tr
                    key={entry.id}
                    className={cn(
                        'border-t align-top',
                        day.aboveLimit && 'bg-amber-50 dark:bg-amber-700/10',
                    )}
                >
                    <td className="px-4 py-2 whitespace-nowrap">
                        {position === 0 ? day.label : ''}
                    </td>
                    <td className="px-4 py-2">{entry.projectLabel}</td>
                    <td className="px-4 py-2">{entry.activity}</td>
                    <td className="px-4 py-2 text-right whitespace-nowrap">
                        {duration(entry.minutes)}
                    </td>
                    <td className="px-4 py-2">
                        {entry.billable ? 'Billable' : 'Non-billable'}
                    </td>
                    <td className="px-4 py-2">
                        {entry.notes}
                        {entry.changed && (
                            <span
                                className="mt-1 block text-xs text-amber-800 dark:text-amber-300"
                                data-test="changed-mark"
                            >
                                {entry.changed.added ? 'Added' : 'Changed'}{' '}
                                after the month ended by {entry.changed.by},{' '}
                                {entry.changed.at}
                            </span>
                        )}
                    </td>
                </tr>
            ))}
            <tr className="border-t bg-muted/30 text-muted-foreground">
                <td className="px-4 py-1.5" colSpan={3}>
                    Subtotal {day.label}{' '}
                    {day.aboveLimit && (
                        <Badge variant="outline">Above {limit} hours</Badge>
                    )}
                </td>
                <td className="px-4 py-1.5 text-right whitespace-nowrap">
                    {duration(day.subtotal)}
                </td>
                <td colSpan={2} />
            </tr>
        </>
    );
}

ReviewMonth.layout = {
    breadcrumbs: [{ title: 'Month approval', href: index() }],
};
