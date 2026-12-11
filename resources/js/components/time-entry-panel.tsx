import { router, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Pencil, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ConfirmAction from '@/components/confirm-action';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { NativeSelect } from '@/components/ui/native-select';
import { cn } from '@/lib/utils';
import {
    destroy,
    repeat as repeatDay,
    store,
    update,
} from '@/routes/timesheet';

export type Activity = {
    id: number;
    name: string;
    isSystem: boolean;
    billable: boolean;
};

const defaultActivity = (project?: { activities: Activity[] }): string =>
    String(
        (
            project?.activities.find((activity) => !activity.isSystem) ??
            project?.activities[0]
        )?.id ?? '',
    );
export type ProjectOption = {
    id: number;
    name: string;
    subProjects: { id: number; name: string }[];
    activities: Activity[];
};
export type Entry = {
    id: number;
    date: string;
    projectId: number;
    subProjectId: number | null;
    projectLabel: string;
    activityId: number;
    activityName: string;
    minutes: number;
    notes: string | null;
    billable: boolean;
};
export type Shortcut = {
    projectId: number;
    subProjectId: number | null;
    activityId: number;
};

export type RepeatSource = {
    from: string;
    label: string;
    count: number;
    minutes: number;
};

export type TimeEntryPanelProps = {
    person: { id: number; name: string; isSelf: boolean };
    date: string;
    today: string;
    dateRange: { min: string; max: string };
    month: {
        status: 'open' | 'approved' | 'locked';
        problem: string | null;
        isPreviousMonth: boolean;
    };
    entries: Entry[];
    dayTotal: number;
    highDailyHours: number;
    /** A day above this many minutes is overtime: the person confirms it before saving. */
    overtimeMinutes: number;
    aboveLimit: boolean;
    projects: ProjectOption[];
    /** Moves the page to another day; the panel keeps its own form values. */
    navigate: (date: string) => void;
    /** Where saving or deleting should return to; the Timesheet when empty. */
    returnTo?: 'dashboard';
    /** Most used project and activity combinations, offered as one-click chips. */
    shortcuts?: Shortcut[];
    /** An earlier day whose entries can be copied onto this empty day. */
    repeat?: RepeatSource | null;
};

export const duration = (minutes: number): string =>
    `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

const shiftDay = (date: string, days: number): string => {
    const value = new Date(`${date}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
};

const longDate = (date: string): string =>
    new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });

const palette = [
    '#03a9f4',
    '#8bc34a',
    '#ff9800',
    '#e91e63',
    '#9c27b0',
    '#009688',
    '#795548',
    '#607d8b',
];

/** A stable colour per project, like the dots in a time tracker's project list. */
const projectColor = (name: string): string => {
    const hash = Array.from(name).reduce(
        (sum, char) => sum * 31 + char.charCodeAt(0),
        7,
    );

    return palette[Math.abs(hash) % palette.length];
};

/**
 * The entry form and the log of the selected day, with its total. Used on the Timesheet and,
 * as a quick-add widget, on the Dashboard.
 */
export default function TimeEntryPanel({
    person,
    date,
    today,
    dateRange,
    month,
    entries,
    dayTotal,
    highDailyHours,
    overtimeMinutes,
    aboveLimit,
    projects,
    navigate,
    returnTo,
    shortcuts = [],
    repeat = null,
}: TimeEntryPanelProps) {
    const hoursInput = useRef<HTMLInputElement>(null);
    const [editing, setEditing] = useState<number | null>(null);
    const [overtime, setOvertime] = useState<{
        kind: 'save' | 'repeat';
        total: number;
    } | null>(null);

    const firstProject =
        projects.find((project) => project.name !== 'Internal') ?? projects[0];

    const form = useForm({
        user_id: person.isSelf ? '' : String(person.id),
        from: returnTo ?? '',
        date,
        project_id: String(firstProject?.id ?? ''),
        sub_project_id: '',
        activity_id: defaultActivity(firstProject),
        hours: '',
        minutes: '',
        notes: '',
    });

    const project = projects.find(
        (option) => String(option.id) === form.data.project_id,
    );
    const canEdit = month.problem === null;
    const overtimeError = (form.errors as Record<string, string | undefined>)
        .overtime;

    useEffect(() => {
        form.setData('date', date);
        setEditing((current) =>
            entries.some((entry) => entry.id === current) ? current : null,
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [date]);

    const go = (to: string) => {
        form.setData('date', to);
        navigate(to);
    };

    const changeProject = (projectId: string) => {
        const next = projects.find((option) => String(option.id) === projectId);

        form.setData((data) => ({
            ...data,
            project_id: projectId,
            sub_project_id: '',
            activity_id: next?.activities.some(
                (option) => String(option.id) === data.activity_id,
            )
                ? data.activity_id
                : defaultActivity(next),
        }));
    };

    useEffect(() => {
        if (editing !== null) {
            hoursInput.current?.focus();
        }
    }, [editing]);

    const startEditing = (entry: Entry) => {
        setEditing(entry.id);
        form.clearErrors();
        form.setData((data) => ({
            ...data,
            date: entry.date,
            project_id: String(entry.projectId),
            sub_project_id: entry.subProjectId
                ? String(entry.subProjectId)
                : '',
            activity_id: String(entry.activityId),
            hours: String(Math.floor(entry.minutes / 60)),
            minutes: String(entry.minutes % 60),
            notes: entry.notes ?? '',
        }));
        hoursInput.current?.focus();
    };

    const chips = shortcuts.flatMap((shortcut) => {
        const chipProject = projects.find(
            (option) => option.id === shortcut.projectId,
        );
        const chipSub = chipProject?.subProjects.find(
            (option) => option.id === shortcut.subProjectId,
        );
        const chipActivity = chipProject?.activities.find(
            (option) => option.id === shortcut.activityId,
        );

        if (
            !chipProject ||
            !chipActivity ||
            (shortcut.subProjectId !== null && !chipSub)
        ) {
            return [];
        }

        return [
            {
                shortcut,
                label: [chipProject.name, chipSub?.name, chipActivity.name]
                    .filter(Boolean)
                    .join(' · '),
            },
        ];
    });

    const applyShortcut = (shortcut: Shortcut) => {
        setEditing(null);
        form.clearErrors();
        form.setData((data) => ({
            ...data,
            project_id: String(shortcut.projectId),
            sub_project_id: shortcut.subProjectId
                ? String(shortcut.subProjectId)
                : '',
            activity_id: String(shortcut.activityId),
        }));
        hoursInput.current?.focus();
    };

    const sendRepeat = (confirmed: boolean) => {
        if (!repeat) {
            return;
        }

        router.post(
            repeatDay.url(),
            {
                date,
                source: repeat.from,
                from: returnTo ?? '',
                ...(person.isSelf ? {} : { user_id: person.id }),
                ...(confirmed ? { overtime_confirmed: 1 } : {}),
            },
            { preserveScroll: true },
        );
    };

    const repeatSource = () => {
        if (!repeat) {
            return;
        }

        const total = dayTotal + repeat.minutes;

        if (person.isSelf && total > overtimeMinutes) {
            setOvertime({ kind: 'repeat', total });

            return;
        }

        sendRepeat(false);
    };

    const cancelEditing = () => {
        setEditing(null);
        form.clearErrors();
        form.reset('hours', 'minutes', 'notes');
    };

    const send = (confirmed: boolean) => {
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(null);
                form.reset('hours', 'minutes', 'notes');
                hoursInput.current?.focus();
            },
        };

        form.transform((data) => ({
            ...data,
            overtime_confirmed: confirmed ? 1 : 0,
        }));

        if (editing !== null) {
            form.put(update.url(editing), options);
        } else {
            form.post(store.url(), options);
        }
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        const minutes =
            (Number(form.data.hours) || 0) * 60 +
            (Number(form.data.minutes) || 0);
        const replaced =
            editing !== null
                ? (entries.find((entry) => entry.id === editing)?.minutes ?? 0)
                : 0;
        const total = dayTotal - replaced + minutes;

        if (person.isSelf && total > overtimeMinutes && total > dayTotal) {
            setOvertime({ kind: 'save', total });

            return;
        }

        send(false);
    };

    const confirmOvertime = () => {
        const pending = overtime;

        setOvertime(null);

        if (pending?.kind === 'repeat') {
            sendRepeat(true);
        } else if (pending) {
            send(true);
        }
    };

    const formCard = (
        <div key="form" className="py-3">
            <section
                className="overflow-hidden rounded-lg border-2 border-primary/30 bg-card shadow-md"
                aria-label={editing !== null ? 'Edit entry' : 'Add entry'}
            >
                <div className="border-b bg-primary/5 px-4 py-2.5 text-sm font-semibold">
                    {editing !== null ? 'Edit entry' : 'Add time'}
                    {!person.isSelf && (
                        <span className="ml-2 font-normal text-muted-foreground">
                            for {person.name}
                        </span>
                    )}
                </div>
                {!canEdit && (
                    <div
                        role="alert"
                        className="border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-200/10 dark:bg-amber-700/10 dark:text-amber-200"
                        data-test="form-disabled-reason"
                    >
                        {month.problem}
                    </div>
                )}
                {canEdit && month.isPreviousMonth && (
                    <div className="border-b border-primary/20 bg-primary/10 px-4 py-2 text-sm text-accent-foreground">
                        This date is in the previous month: the managers of the
                        affected projects will be emailed about your changes.
                    </div>
                )}
                {canEdit &&
                    editing === null &&
                    (repeat || chips.length > 0) && (
                        <div
                            className="flex flex-wrap items-center gap-2 border-b px-3 py-2 text-sm"
                            data-test="quick-entry"
                        >
                            {repeat && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={repeatSource}
                                    data-test="repeat-day"
                                >
                                    Repeat {repeat.label} ({repeat.count}{' '}
                                    {repeat.count === 1 ? 'entry' : 'entries'},{' '}
                                    {duration(repeat.minutes)})
                                </Button>
                            )}
                            {chips.map((chip) => (
                                <button
                                    key={chip.label}
                                    type="button"
                                    onClick={() => applyShortcut(chip.shortcut)}
                                    className="rounded-full border px-3 py-1 text-xs text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    data-test="shortcut"
                                >
                                    {chip.label}
                                </button>
                            ))}
                        </div>
                    )}

                <form onSubmit={submit}>
                    <fieldset disabled={!canEdit}>
                        <div className="flex flex-wrap items-center gap-2 bg-muted/40 p-3">
                            <NativeSelect
                                id="project_id"
                                aria-label="Project"
                                value={form.data.project_id}
                                onChange={(event) =>
                                    changeProject(event.target.value)
                                }
                                className="h-10 w-44 font-medium text-primary"
                            >
                                {projects.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </NativeSelect>

                            {project && project.subProjects.length > 0 && (
                                <NativeSelect
                                    id="sub_project_id"
                                    aria-label="Sub-project"
                                    value={form.data.sub_project_id}
                                    onChange={(event) =>
                                        form.setData(
                                            'sub_project_id',
                                            event.target.value,
                                        )
                                    }
                                    className="h-10 w-40"
                                >
                                    <option value="">No sub-project</option>
                                    {project.subProjects.map((option) => (
                                        <option
                                            key={option.id}
                                            value={option.id}
                                        >
                                            {option.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}

                            <NativeSelect
                                id="activity_id"
                                aria-label="Activity"
                                value={form.data.activity_id}
                                onChange={(event) =>
                                    form.setData(
                                        'activity_id',
                                        event.target.value,
                                    )
                                }
                                className="h-10 w-44"
                            >
                                {project?.activities.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </NativeSelect>

                            <div className="flex items-center gap-1 rounded-md border bg-card px-2">
                                <Input
                                    id="hours"
                                    ref={hoursInput}
                                    type="number"
                                    min={0}
                                    max={24}
                                    step={1}
                                    placeholder="0"
                                    aria-label="Hours"
                                    value={form.data.hours}
                                    onChange={(event) =>
                                        form.setData(
                                            'hours',
                                            event.target.value,
                                        )
                                    }
                                    className="h-9 w-14 border-0 px-1 text-center shadow-none focus-visible:ring-0"
                                />
                                <span className="text-sm text-muted-foreground">
                                    h
                                </span>
                                <Input
                                    type="number"
                                    min={0}
                                    max={59}
                                    step={1}
                                    placeholder="00"
                                    aria-label="Minutes"
                                    value={form.data.minutes}
                                    onChange={(event) =>
                                        form.setData(
                                            'minutes',
                                            event.target.value,
                                        )
                                    }
                                    className="h-9 w-14 border-0 px-1 text-center shadow-none focus-visible:ring-0"
                                />
                                <span className="text-sm text-muted-foreground">
                                    min
                                </span>
                            </div>

                            <Input
                                id="date"
                                type="date"
                                aria-label="Date"
                                value={form.data.date}
                                min={dateRange.min}
                                max={dateRange.max}
                                onChange={(event) =>
                                    event.target.value && go(event.target.value)
                                }
                                className="h-10 w-40"
                            />
                        </div>
                        <div className="border-t px-3 py-3">
                            <Input
                                id="notes"
                                aria-label="Notes"
                                placeholder="What did you work on?"
                                value={form.data.notes}
                                maxLength={1000}
                                onChange={(event) =>
                                    form.setData('notes', event.target.value)
                                }
                                className="h-11 bg-background px-3 text-base"
                            />
                        </div>
                        <div className="flex flex-col-reverse gap-2 border-t bg-muted/40 px-3 py-3 sm:flex-row sm:items-center sm:justify-end">
                            {editing !== null && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="lg"
                                    onClick={cancelEditing}
                                    className="w-full sm:w-auto"
                                >
                                    Cancel
                                </Button>
                            )}
                            <Button
                                size="lg"
                                disabled={form.processing}
                                className="w-full min-w-24 tracking-wide uppercase sm:w-auto"
                                data-test="save-entry-button"
                            >
                                {editing !== null ? 'Save' : 'Add'}
                            </Button>
                        </div>
                    </fieldset>
                </form>

                {(form.errors.date ||
                    form.errors.project_id ||
                    form.errors.sub_project_id ||
                    form.errors.activity_id ||
                    form.errors.hours ||
                    form.errors.minutes ||
                    form.errors.notes ||
                    overtimeError) && (
                    <div className="space-y-1 border-t px-4 py-2">
                        <InputError message={form.errors.hours} />
                        <InputError message={form.errors.minutes} />
                        <InputError message={form.errors.date} />
                        <InputError message={form.errors.project_id} />
                        <InputError message={form.errors.sub_project_id} />
                        <InputError message={form.errors.activity_id} />
                        <InputError message={form.errors.notes} />
                        <InputError message={overtimeError} />
                    </div>
                )}
            </section>
        </div>
    );

    const dayLog = (
        <section
            key="log"
            className="overflow-hidden rounded-lg border bg-card shadow-xs"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b bg-muted/60 px-4 py-2.5">
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Previous day"
                        onClick={() => go(shiftDay(date, -1))}
                    >
                        <ChevronLeft />
                    </Button>
                    <h2 className="font-semibold" data-test="selected-date">
                        {longDate(date)}
                    </h2>
                    {date === today && <Badge>Today</Badge>}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Next day"
                        onClick={() => go(shiftDay(date, 1))}
                    >
                        <ChevronRight />
                    </Button>
                    {date !== today && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => go(today)}
                        >
                            Today
                        </Button>
                    )}
                </div>
                <div className="text-sm text-muted-foreground">
                    Total{' '}
                    <span
                        className="ml-1 text-lg font-bold text-foreground"
                        data-test="day-total"
                    >
                        {duration(dayTotal)}
                    </span>
                </div>
            </header>

            {aboveLimit && (
                <div
                    role="alert"
                    className="border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:border-amber-200/10 dark:bg-amber-700/10 dark:text-amber-200"
                    data-test="high-day-warning"
                >
                    This day adds up to {duration(dayTotal)}, above the{' '}
                    {highDailyHours} h limit. You can still save.
                </div>
            )}

            <ul className="divide-y" data-test="day-log">
                {entries.map((entry) => {
                    const color = projectColor(entry.projectLabel);

                    return (
                        <li
                            key={entry.id}
                            className={cn(
                                'group flex items-center gap-4 px-4 py-3 transition-colors hover:bg-muted/40',
                                editing === entry.id && 'bg-primary/5',
                            )}
                        >
                            <div className="min-w-0 flex-1">
                                <div className="truncate font-medium">
                                    {entry.notes || (
                                        <span className="font-normal text-muted-foreground">
                                            (no description)
                                        </span>
                                    )}
                                </div>
                                <div className="mt-0.5 flex flex-wrap items-center gap-x-2 text-sm">
                                    <span
                                        className="size-2 rounded-full"
                                        style={{ background: color }}
                                    />
                                    <span
                                        className="font-medium"
                                        style={{ color }}
                                    >
                                        {entry.projectLabel}
                                    </span>
                                    <span className="text-muted-foreground">
                                        · {entry.activityName}
                                    </span>
                                </div>
                            </div>
                            <div className="w-20 text-right font-semibold tabular-nums">
                                {duration(entry.minutes)}
                            </div>
                            <div className="flex w-20 justify-end gap-0.5 opacity-60 transition-opacity group-hover:opacity-100">
                                {canEdit && (
                                    <>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Edit"
                                            title="Edit"
                                            onClick={() => startEditing(entry)}
                                        >
                                            <Pencil />
                                        </Button>
                                        <ConfirmAction
                                            label="Delete"
                                            variant="ghost"
                                            size="icon"
                                            icon={<Trash2 />}
                                            title="Delete this entry?"
                                            description={`${entry.projectLabel}, ${entry.activityName}, ${duration(entry.minutes)}.`}
                                            form={destroy.form(
                                                entry.id,
                                                returnTo
                                                    ? {
                                                          query: {
                                                              from: returnTo,
                                                          },
                                                      }
                                                    : undefined,
                                            )}
                                        />
                                    </>
                                )}
                            </div>
                        </li>
                    );
                })}
                {entries.length === 0 && (
                    <li className="px-4 py-8 text-center text-sm text-muted-foreground">
                        No time logged on this day.
                    </li>
                )}
            </ul>
        </section>
    );

    return (
        <>
            {editing !== null ? [dayLog, formCard] : [formCard, dayLog]}

            <Dialog
                open={overtime !== null}
                onOpenChange={(open) => !open && setOvertime(null)}
            >
                <DialogContent data-test="overtime-dialog">
                    <DialogHeader>
                        <DialogTitle>You have overtime</DialogTitle>
                        <DialogDescription>
                            This day will add up to{' '}
                            <b className="text-foreground">
                                {duration(overtime?.total ?? 0)}
                            </b>
                            , which is more than {duration(overtimeMinutes)}. Is
                            this correct? If you answer Yes, the managers of the
                            project will be told by email.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => setOvertime(null)}
                            data-test="overtime-no"
                        >
                            No
                        </Button>
                        <Button
                            type="button"
                            onClick={confirmOvertime}
                            data-test="overtime-yes"
                        >
                            Yes, it is correct
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
