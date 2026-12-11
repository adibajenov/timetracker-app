import { Form, Head, Link, router } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import PersonController from '@/actions/App/Http/Controllers/PersonController';
import MultiSelect from '@/components/multi-select';
import PeopleTabs from '@/components/people-tabs';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useInitials } from '@/hooks/use-initials';
import { create, index, show } from '@/routes/people';

type Person = {
    id: number;
    name: string;
    email: string;
    photoUrl: string | null;
    role: string;
    isManager: boolean;
    canOpen: boolean;
};

type Group = {
    id: number;
    name: string;
    isSystem: boolean;
    people: Person[];
};

type FlatPerson = {
    id: number;
    name: string;
    email: string;
    photoUrl: string | null;
    role: string;
    canOpen: boolean;
};

type Props = {
    groups?: Group[];
    people?: FlatPerson[];
    filters: { q: string; project: string[]; role: string[]; grouped: boolean };
    projectOptions: { id: number; name: string }[];
    canCreate: boolean;
};

const roleOptions = [
    { value: 'owner', label: 'Owner' },
    { value: 'admin', label: 'Admin' },
    { value: 'user', label: 'User' },
    { value: 'manager', label: 'Manages a project' },
];

const roleLabel = (role: string): string =>
    role.charAt(0).toUpperCase() + role.slice(1);

/**
 * A row opens the person when the viewer may open them. Clicking the name link itself is left
 * to the link, so the page is not visited twice.
 */
function rowProps(person: { id: number; canOpen: boolean }) {
    if (!person.canOpen) {
        return { className: 'border-t' };
    }

    return {
        className: 'cursor-pointer border-t hover:bg-muted/50',
        onClick: (event: MouseEvent<HTMLTableRowElement>) => {
            if (!(event.target as HTMLElement).closest('a')) {
                router.visit(show(person.id));
            }
        },
    };
}

export default function People({
    groups,
    people,
    filters,
    projectOptions,
    canCreate,
}: Props) {
    const getInitials = useInitials();
    const hasFilters =
        filters.q !== '' ||
        filters.project.length > 0 ||
        filters.role.length > 0 ||
        filters.grouped;

    return (
        <>
            <Head title="People" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <PeopleTabs />

                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            People
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Everyone you can see, in one list. Tick Group by
                            project to see them under each project.
                        </p>
                    </div>
                    {canCreate && (
                        <Button asChild>
                            <Link href={create()}>Add person</Link>
                        </Button>
                    )}
                </div>

                <Form
                    {...PersonController.index.form()}
                    className="flex flex-wrap items-end gap-3"
                >
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Search
                        <Input
                            type="search"
                            name="q"
                            defaultValue={filters.q}
                            placeholder="Name or email"
                            className="w-56"
                        />
                    </label>
                    <div className="grid gap-1 text-sm text-muted-foreground">
                        Project
                        <MultiSelect
                            name="project"
                            selected={filters.project}
                            options={projectOptions.map((project) => ({
                                value: String(project.id),
                                label: project.name,
                            }))}
                            placeholder="All projects"
                            noun="projects"
                            className="w-52"
                        />
                    </div>
                    <div className="grid gap-1 text-sm text-muted-foreground">
                        Role
                        <MultiSelect
                            name="role"
                            selected={filters.role}
                            options={roleOptions}
                            placeholder="All roles"
                            noun="roles"
                            className="w-48"
                        />
                    </div>
                    <label className="flex items-center gap-2 py-2 text-sm">
                        <input
                            type="checkbox"
                            name="grouped"
                            value="1"
                            defaultChecked={filters.grouped}
                            onChange={(event) =>
                                event.currentTarget.form?.requestSubmit()
                            }
                            className="size-4"
                            data-test="group-by-project"
                        />
                        Group by project
                    </label>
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

                {people && (
                    <div className="overflow-x-auto rounded-lg border">
                        <table
                            className="w-full text-sm"
                            data-test="all-people"
                        >
                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Name
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Email
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Role
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {people.map((person) => (
                                    <tr key={person.id} {...rowProps(person)}>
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
                                                        {getInitials(
                                                            person.name,
                                                        )}
                                                    </AvatarFallback>
                                                </Avatar>
                                                {person.canOpen ? (
                                                    <Link
                                                        href={show(person.id)}
                                                        className="font-medium underline-offset-4 hover:underline"
                                                    >
                                                        {person.name}
                                                    </Link>
                                                ) : (
                                                    person.name
                                                )}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2">
                                            {person.email}
                                        </td>
                                        <td className="px-4 py-2">
                                            {roleLabel(person.role)}
                                        </td>
                                    </tr>
                                ))}
                                {people.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="px-4 py-6 text-center text-muted-foreground"
                                        >
                                            No people found.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                )}

                {groups?.map((group) => (
                    <section key={group.id} className="space-y-2">
                        <h2 className="flex items-center gap-2 font-medium">
                            {group.name}
                            {group.isSystem && (
                                <Badge variant="secondary">System</Badge>
                            )}
                            <span className="text-sm font-normal text-muted-foreground">
                                {group.people.length}{' '}
                                {group.people.length === 1
                                    ? 'person'
                                    : 'people'}
                            </span>
                        </h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table
                                className="w-full text-sm"
                                data-test={`group-${group.id}`}
                            >
                                <thead className="bg-muted/50 text-left text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Name
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Email
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Role
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            On this project
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {group.people.map((person) => (
                                        <tr
                                            key={person.id}
                                            {...rowProps(person)}
                                        >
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
                                                            {getInitials(
                                                                person.name,
                                                            )}
                                                        </AvatarFallback>
                                                    </Avatar>
                                                    {person.canOpen ? (
                                                        <Link
                                                            href={show(
                                                                person.id,
                                                            )}
                                                            className="font-medium underline-offset-4 hover:underline"
                                                        >
                                                            {person.name}
                                                        </Link>
                                                    ) : (
                                                        person.name
                                                    )}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2">
                                                {person.email}
                                            </td>
                                            <td className="px-4 py-2">
                                                {roleLabel(person.role)}
                                            </td>
                                            <td className="px-4 py-2">
                                                {person.isManager && (
                                                    <Badge variant="secondary">
                                                        Manager
                                                    </Badge>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ))}

                {groups && groups.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        No people found.
                    </p>
                )}
            </div>
        </>
    );
}

People.layout = {
    breadcrumbs: [
        {
            title: 'People',
            href: index(),
        },
    ],
};
