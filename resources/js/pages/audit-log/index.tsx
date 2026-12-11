import { Form, Head, Link } from '@inertiajs/react';
import AuditLogController from '@/actions/App/Http/Controllers/AuditLogController';
import Pager, { type Pagination } from '@/components/pager';
import SettingsTabs from '@/components/settings-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { index, show } from '@/routes/audit-log';

type Entry = {
    id: number;
    when: string;
    who: string;
    action: string;
    subject: string;
};

type Props = {
    entries: Entry[];
    pagination: Pagination;
    filters: {
        from: string;
        to: string;
        who: string;
        action: string;
        q: string;
    };
    people: { id: number; name: string }[];
    actions: { value: string; label: string }[];
};

export default function AuditLog({
    entries,
    pagination,
    filters,
    people,
    actions,
}: Props) {
    const hasFilters = Object.values(filters).some((value) => value !== '');

    return (
        <>
            <Head title="Audit log" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <SettingsTabs />

                <div>
                    <h1 className="text-2xl font-bold tracking-tight">
                        Audit log
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        What happened in the application, newest first. This
                        history is read-only.
                    </p>
                </div>

                <Form
                    {...AuditLogController.index.form()}
                    className="flex flex-wrap items-end gap-3"
                >
                    <input
                        type="hidden"
                        name="perPage"
                        value={pagination.perPage}
                    />
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        From
                        <Input
                            type="date"
                            name="from"
                            defaultValue={filters.from}
                            className="w-40"
                        />
                    </label>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        To
                        <Input
                            type="date"
                            name="to"
                            defaultValue={filters.to}
                            className="w-40"
                        />
                    </label>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Who
                        <NativeSelect
                            name="who"
                            defaultValue={filters.who}
                            className="w-48"
                        >
                            <option value="">Anyone</option>
                            {people.map((person) => (
                                <option key={person.id} value={person.id}>
                                    {person.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </label>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Action
                        <NativeSelect
                            name="action"
                            defaultValue={filters.action}
                            className="w-56"
                        >
                            <option value="">All actions</option>
                            {actions.map((action) => (
                                <option key={action.value} value={action.value}>
                                    {action.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </label>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Subject
                        <Input
                            type="search"
                            name="q"
                            defaultValue={filters.q}
                            placeholder="Search the subject"
                            className="w-56"
                        />
                    </label>
                    <Button type="submit" variant="secondary">
                        Filter
                    </Button>
                    {hasFilters && (
                        <Button variant="ghost" asChild>
                            <Link href={index()}>Reset</Link>
                        </Button>
                    )}
                </Form>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">When</th>
                                <th className="px-4 py-2 font-medium">Who</th>
                                <th className="px-4 py-2 font-medium">
                                    Action
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Subject
                                </th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {entries.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        No entries found.
                                    </td>
                                </tr>
                            )}
                            {entries.map((entry) => (
                                <tr key={entry.id} className="border-t">
                                    <td className="px-4 py-2 whitespace-nowrap">
                                        {entry.when}
                                    </td>
                                    <td className="px-4 py-2">{entry.who}</td>
                                    <td className="px-4 py-2">
                                        {entry.action}
                                    </td>
                                    <td className="px-4 py-2">
                                        {entry.subject}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        <Link
                                            href={show(entry.id)}
                                            className="underline underline-offset-4"
                                        >
                                            Details
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <Pager pagination={pagination} />
            </div>
        </>
    );
}

AuditLog.layout = {
    breadcrumbs: [
        {
            title: 'Audit log',
            href: index(),
        },
    ],
};
