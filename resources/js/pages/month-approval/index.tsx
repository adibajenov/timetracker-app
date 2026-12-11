import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { useMemo, useState } from 'react';
import PeopleTabs from '@/components/people-tabs';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { NativeSelect } from '@/components/ui/native-select';
import { useInitials } from '@/hooks/use-initials';
import { index, show } from '@/routes/month-approval';

type Person = {
    id: number;
    name: string;
    photoUrl: string | null;
    projects: string[];
    minutes: number;
    approved: boolean;
    approvedBy: string | null;
    approvedAt: string | null;
    selfApproved: boolean;
};

type Props = {
    month: string;
    months: { value: string; label: string }[];
    people: Person[];
};

type SortKey = 'name' | 'status';

const statusLabel = (person: Person): string =>
    person.approved ? 'Approved' : 'Pending';

const duration = (minutes: number): string =>
    `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, '0')}m`;

export default function MonthApproval({ month, months, people }: Props) {
    const getInitials = useInitials();
    const [sort, setSort] = useState<{ key: SortKey; ascending: boolean }>({
        key: 'name',
        ascending: true,
    });

    const sorted = useMemo(() => {
        const text = (person: Person): string =>
            sort.key === 'name' ? person.name : statusLabel(person);

        return [...people].sort(
            (a, b) =>
                (sort.ascending ? 1 : -1) *
                    text(a).localeCompare(text(b), undefined, {
                        sensitivity: 'base',
                    }) || a.name.localeCompare(b.name),
        );
    }, [people, sort]);

    const toggleSort = (key: SortKey) =>
        setSort((current) => ({
            key,
            ascending: current.key === key ? !current.ascending : true,
        }));

    const sortableHeader = (key: SortKey, title: string) => {
        const active = sort.key === key;
        const Icon = !active
            ? ArrowUpDown
            : sort.ascending
              ? ArrowUp
              : ArrowDown;

        return (
            <th
                className="px-4 py-2 font-medium"
                aria-sort={
                    !active
                        ? 'none'
                        : sort.ascending
                          ? 'ascending'
                          : 'descending'
                }
            >
                <button
                    type="button"
                    onClick={() => toggleSort(key)}
                    className="inline-flex items-center gap-1 hover:text-foreground"
                    data-test={`sort-${key}`}
                >
                    {title}
                    <Icon
                        className={active ? 'size-3.5' : 'size-3.5 opacity-50'}
                    />
                </button>
            </th>
        );
    };

    return (
        <>
            <Head title="Month approval" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <PeopleTabs />

                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Month approval
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Only months that have ended can be approved. Open a
                            person to review everything they logged, then
                            approve.
                        </p>
                    </div>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Month
                        <NativeSelect
                            value={month}
                            onChange={(event) =>
                                router.get(
                                    index.url({
                                        query: { month: event.target.value },
                                    }),
                                )
                            }
                            className="w-48"
                            data-test="month-select"
                        >
                            {months.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </label>
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm" data-test="people">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                {sortableHeader('name', 'Person')}
                                <th className="px-4 py-2 font-medium">
                                    Projects
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Month total
                                </th>
                                {sortableHeader('status', 'Status')}
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {sorted.map((person) => (
                                <tr key={person.id} className="border-t">
                                    <td className="px-4 py-2">
                                        <span className="flex items-center gap-2">
                                            <Avatar className="h-7 w-7 overflow-hidden rounded-full">
                                                <AvatarImage
                                                    className="object-cover"
                                                    src={
                                                        person.photoUrl ??
                                                        undefined
                                                    }
                                                    alt={person.name}
                                                />
                                                <AvatarFallback className="bg-neutral-200 text-xs text-black dark:bg-neutral-700 dark:text-white">
                                                    {getInitials(person.name)}
                                                </AvatarFallback>
                                            </Avatar>
                                            {person.name}
                                        </span>
                                    </td>
                                    <td className="px-4 py-2 text-muted-foreground">
                                        {person.projects.length > 0
                                            ? person.projects.join(', ')
                                            : '–'}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        {duration(person.minutes)}
                                    </td>
                                    <td className="px-4 py-2">
                                        {person.approved ? (
                                            <div className="space-y-1">
                                                <Badge>Approved</Badge>{' '}
                                                {person.selfApproved && (
                                                    <Badge variant="secondary">
                                                        Self-approved
                                                    </Badge>
                                                )}
                                                <div className="text-xs text-muted-foreground">
                                                    {person.approvedBy},{' '}
                                                    {person.approvedAt}
                                                </div>
                                            </div>
                                        ) : (
                                            <Badge variant="outline">
                                                Pending
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        <Link
                                            href={show([person.id, month])}
                                            className="underline-offset-4 hover:underline"
                                        >
                                            Review
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                            {people.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        Nobody to approve.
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

MonthApproval.layout = {
    breadcrumbs: [{ title: 'Month approval', href: index() }],
};
