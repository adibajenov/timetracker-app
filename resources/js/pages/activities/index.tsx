import { Form, Head, Link } from '@inertiajs/react';
import ActivityController from '@/actions/App/Http/Controllers/ActivityController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { create, index, show } from '@/routes/activities';

type Activity = {
    id: number;
    name: string;
    billability: string;
    billabilityLabel: string;
    isActive: boolean;
    isSystem: boolean;
};

type Props = {
    activities: Activity[];
    filters: { q: string; billability: string; status: string };
    billabilities: { value: string; label: string }[];
    canManage: boolean;
};

export default function Activities({
    activities,
    filters,
    billabilities,
    canManage,
}: Props) {
    const hasFilters = Object.values(filters).some((value) => value !== '');

    return (
        <>
            <Head title="Activities" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Activities
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            The kinds of work that time can be recorded against.
                            {!canManage && ' This list is read-only.'}
                        </p>
                    </div>
                    {canManage && (
                        <Button asChild>
                            <Link href={create()}>Add activity</Link>
                        </Button>
                    )}
                </div>

                <Form
                    {...ActivityController.index.form()}
                    className="flex flex-wrap items-end gap-3"
                >
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Name
                        <Input
                            type="search"
                            name="q"
                            defaultValue={filters.q}
                            placeholder="Search by name"
                            className="w-56"
                        />
                    </label>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Default billability
                        <NativeSelect
                            name="billability"
                            defaultValue={filters.billability}
                            className="w-56"
                        >
                            <option value="">All</option>
                            {billabilities.map((billability) => (
                                <option
                                    key={billability.value}
                                    value={billability.value}
                                >
                                    {billability.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </label>
                    {canManage && (
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            Status
                            <NativeSelect
                                name="status"
                                defaultValue={filters.status}
                                className="w-40"
                            >
                                <option value="">All</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </NativeSelect>
                        </label>
                    )}
                    <Button type="submit" variant="secondary">
                        Filter
                    </Button>
                    {hasFilters && (
                        <Link
                            href={index()}
                            className="py-2 text-sm text-muted-foreground underline"
                        >
                            Reset
                        </Link>
                    )}
                </Form>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm" data-test="activities">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">Name</th>
                                <th className="px-4 py-2 font-medium">
                                    Default billability
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {activities.map((activity) => (
                                <tr
                                    key={activity.id}
                                    className={
                                        activity.isActive
                                            ? 'border-t'
                                            : 'border-t text-muted-foreground'
                                    }
                                >
                                    <td className="px-4 py-2">
                                        {canManage ? (
                                            <Link
                                                href={show(activity.id)}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {activity.name}
                                            </Link>
                                        ) : (
                                            activity.name
                                        )}{' '}
                                        {activity.isSystem && (
                                            <Badge variant="secondary">
                                                System
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="px-4 py-2">
                                        {activity.billability === 'non_billable'
                                            ? 'Non-billable (locked)'
                                            : activity.billabilityLabel}
                                    </td>
                                    <td className="px-4 py-2">
                                        <Badge
                                            variant={
                                                activity.isActive
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                        >
                                            {activity.isActive
                                                ? 'Active'
                                                : 'Inactive'}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                            {activities.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={3}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        No activities found.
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

Activities.layout = {
    breadcrumbs: [
        {
            title: 'Activities',
            href: index(),
        },
    ],
};
