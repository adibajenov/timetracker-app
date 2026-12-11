import { Form, Head, Link } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { index as peopleIndex, show as showPerson } from '@/routes/people';
import { create, index, show } from '@/routes/projects';
import { show as showSubProject } from '@/routes/projects/sub-projects';

type SubProject = {
    id: number;
    projectId: number;
    name: string;
    isActive: boolean;
};

type Project = {
    id: number;
    name: string;
    isActive: boolean;
    isSystem: boolean;
    canOpen: boolean;
    managers: { id: number; name: string; canOpen: boolean }[];
    people: number;
    subProjectCount: number;
    subProjects: SubProject[];
};

type Props = {
    projects: Project[];
    filters: { q: string; status: string; manager: string };
    managerOptions: { id: number; name: string }[];
    showManagement: boolean;
    canCreate: boolean;
};

const StatusBadge = ({ active }: { active: boolean }) => (
    <Badge variant={active ? 'default' : 'outline'}>
        {active ? 'Active' : 'Inactive'}
    </Badge>
);

export default function Projects({
    projects,
    filters,
    managerOptions,
    showManagement,
    canCreate,
}: Props) {
    const hasFilters = Object.values(filters).some((value) => value !== '');
    const columns = showManagement ? 5 : 2;

    // Projects start collapsed; a search also looks inside sub-projects, so those start open.
    const [expanded, setExpanded] = useState<Set<number>>(
        () =>
            new Set(
                filters.q === ''
                    ? []
                    : projects
                          .filter((project) => project.subProjects.length > 0)
                          .map((project) => project.id),
            ),
    );

    const toggle = (id: number) =>
        setExpanded((current) => {
            const next = new Set(current);

            if (!next.delete(id)) {
                next.add(id);
            }

            return next;
        });

    return (
        <>
            <Head title="Projects" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Projects
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            The projects time is recorded on, with their
                            sub-projects.
                            {!showManagement && ' This list is read-only.'}
                        </p>
                    </div>
                    {canCreate && (
                        <Button asChild>
                            <Link href={create()}>Add project</Link>
                        </Button>
                    )}
                </div>

                <Form
                    {...ProjectController.index.form()}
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
                    {showManagement && (
                        <label className="grid gap-1 text-sm text-muted-foreground">
                            Manager
                            <NativeSelect
                                name="manager"
                                defaultValue={filters.manager}
                                className="w-48"
                            >
                                <option value="">All managers</option>
                                {managerOptions.map((manager) => (
                                    <option key={manager.id} value={manager.id}>
                                        {manager.name}
                                    </option>
                                ))}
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
                    <table className="w-full text-sm" data-test="projects">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">Name</th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                {showManagement && (
                                    <>
                                        <th className="px-4 py-2 font-medium">
                                            Managers
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            People
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Sub-projects
                                        </th>
                                    </>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {projects.map((project) => (
                                <ProjectRows
                                    key={project.id}
                                    project={project}
                                    showManagement={showManagement}
                                    isExpanded={expanded.has(project.id)}
                                    onToggle={() => toggle(project.id)}
                                />
                            ))}
                            {projects.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={columns}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        No projects found.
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

function ProjectRows({
    project,
    showManagement,
    isExpanded,
    onToggle,
}: {
    project: Project;
    showManagement: boolean;
    isExpanded: boolean;
    onToggle: () => void;
}) {
    const hasSubProjects = project.subProjects.length > 0;
    const Chevron = isExpanded ? ChevronDown : ChevronRight;

    return (
        <>
            <tr
                className={
                    project.isActive
                        ? 'border-t'
                        : 'border-t text-muted-foreground'
                }
            >
                <td className="px-4 py-2">
                    <span className="flex items-center gap-1">
                        {hasSubProjects ? (
                            <button
                                type="button"
                                onClick={onToggle}
                                aria-expanded={isExpanded}
                                aria-label={`${isExpanded ? 'Collapse' : 'Expand'} sub-projects of ${project.name}`}
                                className="-ml-1 rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                                <Chevron className="size-4" />
                            </button>
                        ) : (
                            <span className="inline-block size-4 shrink-0" />
                        )}
                        {project.canOpen ? (
                            <Link
                                href={show(project.id)}
                                className="font-medium underline-offset-4 hover:underline"
                            >
                                {project.name}
                            </Link>
                        ) : (
                            project.name
                        )}{' '}
                        {project.isSystem && (
                            <Badge variant="secondary">System</Badge>
                        )}
                    </span>
                </td>
                <td className="px-4 py-2">
                    <StatusBadge active={project.isActive} />
                </td>
                {showManagement && (
                    <>
                        <td className="px-4 py-2">
                            {project.managers.length === 0
                                ? '–'
                                : project.managers.map((manager, position) => (
                                      <span key={manager.id}>
                                          {position > 0 && ', '}
                                          {manager.canOpen ? (
                                              <Link
                                                  href={showPerson(manager.id)}
                                                  className="underline-offset-4 hover:underline"
                                              >
                                                  {manager.name}
                                              </Link>
                                          ) : (
                                              manager.name
                                          )}
                                      </span>
                                  ))}
                        </td>
                        <td className="px-4 py-2 text-right">
                            {project.canOpen ? (
                                <Link
                                    href={peopleIndex({
                                        query: { project: [project.id] },
                                    })}
                                    className="underline-offset-4 hover:underline"
                                    title={`Show the people on ${project.name}`}
                                >
                                    {project.people}
                                </Link>
                            ) : (
                                project.people
                            )}
                        </td>
                        <td className="px-4 py-2 text-right">
                            {project.subProjectCount > 0 && (
                                <button
                                    type="button"
                                    onClick={onToggle}
                                    aria-expanded={isExpanded}
                                    aria-label={`${isExpanded ? 'Collapse' : 'Expand'} sub-projects of ${project.name}`}
                                    className="inline-block min-w-6 cursor-pointer rounded-full bg-emerald-700 px-2 py-0.5 text-center text-xs font-medium text-white hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500"
                                    data-test="sub-project-count"
                                >
                                    {project.subProjectCount}
                                </button>
                            )}
                        </td>
                    </>
                )}
            </tr>
            {isExpanded &&
                project.subProjects.map((sub) => (
                    <tr
                        key={sub.id}
                        className={
                            sub.isActive
                                ? 'border-t bg-muted/20'
                                : 'border-t bg-muted/20 text-muted-foreground'
                        }
                    >
                        <td className="py-2 pr-4 pl-10">
                            {project.canOpen ? (
                                <Link
                                    href={showSubProject([
                                        sub.projectId,
                                        sub.id,
                                    ])}
                                    className="underline-offset-4 hover:underline"
                                >
                                    {sub.name}
                                </Link>
                            ) : (
                                sub.name
                            )}
                        </td>
                        <td className="px-4 py-2">
                            <StatusBadge active={sub.isActive} />
                        </td>
                        {showManagement && (
                            <td
                                colSpan={3}
                                className="px-4 py-2 text-muted-foreground"
                            >
                                Same as project
                            </td>
                        )}
                    </tr>
                ))}
        </>
    );
}

Projects.layout = {
    breadcrumbs: [
        {
            title: 'Projects',
            href: index(),
        },
    ],
};
