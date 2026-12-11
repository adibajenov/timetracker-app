import { Form, Head, Link } from '@inertiajs/react';
import ProjectActivityController from '@/actions/App/Http/Controllers/ProjectActivityController';
import ProjectAssignmentController from '@/actions/App/Http/Controllers/ProjectAssignmentController';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import SubProjectController from '@/actions/App/Http/Controllers/SubProjectController';
import ConfirmAction from '@/components/confirm-action';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { index } from '@/routes/projects';
import { show as showSubProject } from '@/routes/projects/sub-projects';

type Person = { id: number; name: string; isManager: boolean };
type Candidate = { id: number; name: string };

type Props = {
    project: {
        id: number;
        name: string;
        isActive: boolean;
        isSystem: boolean;
        canDeletePermanently: boolean;
    };
    can: {
        update: boolean;
        manageManagers: boolean;
        managePeople: boolean;
        manageSubProjects: boolean;
        manageActivities: boolean;
        delete: boolean;
    };
    managers: Person[];
    people: Person[];
    peopleCount: number;
    managerCandidates: Candidate[];
    personCandidates: Candidate[];
    subProjects: {
        id: number;
        name: string;
        isActive: boolean;
        canDeletePermanently: boolean;
    }[];
    activities: {
        id: number;
        name: string;
        isSystem: boolean;
        isActive: boolean;
        locked: boolean;
        enabled: boolean;
        billing: string;
    }[];
};

function Section({
    title,
    children,
    tone,
}: {
    title: React.ReactNode;
    children: React.ReactNode;
    tone?: 'danger';
}) {
    return (
        <Card className={tone === 'danger' ? 'border-destructive/40' : ''}>
            <CardHeader>
                <CardTitle
                    className={tone === 'danger' ? 'text-destructive' : ''}
                >
                    {title}
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-4 text-sm">{children}</CardContent>
        </Card>
    );
}

function AddPerson({
    form,
    candidates,
    label,
    testId,
}: {
    form: { action: string; method: 'get' | 'post' };
    candidates: Candidate[];
    label: string;
    testId: string;
}) {
    if (candidates.length === 0) {
        return null;
    }

    return (
        <Form {...form} className="flex flex-wrap items-center gap-2">
            {({ processing }) => (
                <>
                    <NativeSelect
                        name="user_id"
                        aria-label="Person"
                        className="w-60"
                    >
                        {candidates.map((candidate) => (
                            <option key={candidate.id} value={candidate.id}>
                                {candidate.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <Button
                        variant="secondary"
                        disabled={processing}
                        data-test={testId}
                    >
                        {label}
                    </Button>
                </>
            )}
        </Form>
    );
}

export default function ShowProject({
    project,
    can,
    managers,
    people,
    peopleCount,
    managerCandidates,
    personCandidates,
    subProjects,
    activities,
}: Props) {
    return (
        <>
            <Head title={project.name} />

            <div className="mx-auto w-full max-w-3xl space-y-6 p-4">
                <Link
                    href={index()}
                    className="text-sm text-muted-foreground underline"
                >
                    ← Projects
                </Link>

                <div className="flex items-center gap-3">
                    <h1 className="text-2xl font-bold tracking-tight">
                        {project.name}
                    </h1>
                    <Badge variant={project.isActive ? 'default' : 'outline'}>
                        {project.isActive ? 'Active' : 'Inactive'}
                    </Badge>
                    {project.isSystem && (
                        <Badge variant="secondary">System</Badge>
                    )}
                </div>

                <Section title="Details">
                    {project.isSystem ? (
                        <p className="text-muted-foreground">
                            Internal is the built-in project everyone is
                            assigned to, for Legal Holiday, Vacation, Bench and
                            other non-client time. Its name and Active switch
                            are locked, it cannot be deleted and it has no
                            sub-projects.
                        </p>
                    ) : (
                        <Form
                            {...ProjectController.update.form(project.id)}
                            options={{ preserveScroll: true }}
                            className="space-y-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            required
                                            maxLength={100}
                                            defaultValue={project.name}
                                            disabled={!can.update}
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="grid gap-2">
                                        <label className="flex items-center gap-2 font-medium">
                                            <input
                                                type="hidden"
                                                name="is_active"
                                                value="0"
                                            />
                                            <input
                                                type="checkbox"
                                                name="is_active"
                                                value="1"
                                                defaultChecked={
                                                    project.isActive
                                                }
                                                disabled={!can.update}
                                                className="size-4"
                                            />
                                            Active
                                        </label>
                                        <p className="text-muted-foreground">
                                            An inactive project accepts no new
                                            time entries and is hidden from the
                                            entry form. It is left out of
                                            reports unless time was logged on it
                                            in the reported period. Existing
                                            time is never touched.
                                        </p>
                                    </div>

                                    {can.update && (
                                        <Button
                                            disabled={processing}
                                            data-test="save-project-button"
                                        >
                                            Save
                                        </Button>
                                    )}
                                </>
                            )}
                        </Form>
                    )}
                </Section>

                {!project.isSystem && (
                    <Section title="Managers">
                        <table className="w-full">
                            <tbody data-test="managers">
                                {managers.map((manager) => (
                                    <tr key={manager.id} className="border-t">
                                        <td className="py-2">{manager.name}</td>
                                        <td className="py-2 text-right">
                                            {can.manageManagers && (
                                                <ConfirmAction
                                                    label="Remove"
                                                    variant="link"
                                                    size="sm"
                                                    title={`Remove ${manager.name} as manager?`}
                                                    description="They stay on the project as a person, but no longer manage it."
                                                    form={ProjectAssignmentController.destroyManager.form(
                                                        [
                                                            project.id,
                                                            manager.id,
                                                        ],
                                                    )}
                                                />
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {managers.length === 0 && (
                                    <tr>
                                        <td className="py-2 text-muted-foreground">
                                            No managers yet.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                        {can.manageManagers && (
                            <AddPerson
                                form={ProjectAssignmentController.storeManager.form(
                                    project.id,
                                )}
                                candidates={managerCandidates}
                                label="Add manager"
                                testId="add-manager-button"
                            />
                        )}
                        <p className="text-muted-foreground">
                            Only the Owner and Admins change this list.
                        </p>
                    </Section>
                )}

                <Section title="People">
                    {project.isSystem ? (
                        <p className="text-muted-foreground">
                            Everyone ({peopleCount} people) is assigned to
                            Internal automatically, and it cannot be removed.
                        </p>
                    ) : (
                        <>
                            <table className="w-full">
                                <tbody data-test="people">
                                    {people.map((person) => (
                                        <tr
                                            key={person.id}
                                            className="border-t"
                                        >
                                            <td className="py-2">
                                                {person.name}{' '}
                                                {person.isManager && (
                                                    <Badge variant="secondary">
                                                        Manager
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="py-2 text-right">
                                                {can.managePeople && (
                                                    <ConfirmAction
                                                        label="Remove"
                                                        variant="link"
                                                        size="sm"
                                                        title={`Remove ${person.name} from ${project.name}?`}
                                                        description="They can no longer record time on this project."
                                                        form={ProjectAssignmentController.destroyPerson.form(
                                                            [
                                                                project.id,
                                                                person.id,
                                                            ],
                                                        )}
                                                    />
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                    {people.length === 0 && (
                                        <tr>
                                            <td className="py-2 text-muted-foreground">
                                                Nobody is assigned yet.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                            {can.managePeople && (
                                <AddPerson
                                    form={ProjectAssignmentController.storePerson.form(
                                        project.id,
                                    )}
                                    candidates={personCandidates}
                                    label="Add person"
                                    testId="add-person-button"
                                />
                            )}
                            <p className="text-muted-foreground">
                                The project's own Active switch is the only
                                active/inactive flag; there is no separate
                                status per person.
                            </p>
                        </>
                    )}
                </Section>

                <Section title="Sub-projects">
                    <table className="w-full">
                        <tbody data-test="sub-projects">
                            {subProjects.map((sub) => (
                                <tr key={sub.id} className="border-t">
                                    <td className="py-2">
                                        <Link
                                            href={showSubProject([
                                                project.id,
                                                sub.id,
                                            ])}
                                            className="underline-offset-4 hover:underline"
                                        >
                                            {sub.name}
                                        </Link>{' '}
                                        {!sub.isActive && (
                                            <Badge variant="outline">
                                                Inactive
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="flex justify-end gap-1 py-2">
                                        {can.manageSubProjects && (
                                            <>
                                                <ConfirmAction
                                                    label="Delete"
                                                    variant="link"
                                                    size="sm"
                                                    title={`Delete ${sub.name}?`}
                                                    description="It disappears from lists and the entry form. Its past time stays in reports."
                                                    form={SubProjectController.destroy.form(
                                                        [project.id, sub.id],
                                                    )}
                                                />
                                                <ConfirmAction
                                                    label="Delete permanently"
                                                    variant="link"
                                                    size="sm"
                                                    disabled={
                                                        !sub.canDeletePermanently
                                                    }
                                                    title={`Delete ${sub.name} permanently?`}
                                                    description="This cannot be undone."
                                                    form={SubProjectController.forceDestroy.form(
                                                        [project.id, sub.id],
                                                    )}
                                                />
                                            </>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {subProjects.length === 0 && (
                                <tr>
                                    <td className="py-2 text-muted-foreground">
                                        No sub-projects yet.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                    {can.manageSubProjects && (
                        <Form
                            {...SubProjectController.store.form(project.id)}
                            resetOnSuccess
                            className="space-y-1"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Input
                                            name="name"
                                            placeholder="Sub-project name"
                                            aria-label="Sub-project name"
                                            maxLength={100}
                                            className="w-60"
                                        />
                                        <Button
                                            variant="secondary"
                                            disabled={processing}
                                            data-test="add-sub-project-button"
                                        >
                                            Add sub-project
                                        </Button>
                                    </div>
                                    <InputError message={errors.name} />
                                </>
                            )}
                        </Form>
                    )}
                    <p className="text-muted-foreground">
                        Sub-projects stay one level deep. Delete permanently is
                        offered only when no time has been tracked on the
                        sub-project.
                    </p>
                </Section>

                <Section title="Activities">
                    <Form
                        {...ProjectActivityController.update.form(project.id)}
                        options={{ preserveScroll: true }}
                        className="space-y-4"
                    >
                        {({ processing }) => (
                            <>
                                <table
                                    className="w-full"
                                    data-test="activities"
                                >
                                    <thead className="text-left text-muted-foreground">
                                        <tr>
                                            <th className="py-1 font-medium">
                                                Enabled activity
                                            </th>
                                            <th className="py-1 font-medium">
                                                Billing
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {activities.map((activity) => (
                                            <tr
                                                key={activity.id}
                                                className="border-t"
                                            >
                                                <td className="py-2">
                                                    <label className="flex items-center gap-2">
                                                        <input
                                                            type="checkbox"
                                                            name="enabled[]"
                                                            value={activity.id}
                                                            defaultChecked={
                                                                activity.enabled
                                                            }
                                                            disabled={
                                                                activity.isSystem ||
                                                                !can.manageActivities
                                                            }
                                                            className="size-4"
                                                        />
                                                        {activity.name}
                                                        {activity.isSystem && (
                                                            <Badge variant="secondary">
                                                                Always enabled
                                                            </Badge>
                                                        )}
                                                        {!activity.isActive && (
                                                            <Badge variant="outline">
                                                                Inactive
                                                            </Badge>
                                                        )}
                                                    </label>
                                                </td>
                                                <td className="py-2">
                                                    {activity.isSystem ||
                                                    activity.locked ? (
                                                        <Badge variant="secondary">
                                                            Non-billable
                                                            (locked)
                                                        </Badge>
                                                    ) : (
                                                        <NativeSelect
                                                            name={`billing[${activity.id}]`}
                                                            aria-label={`Billing for ${activity.name}`}
                                                            defaultValue={
                                                                activity.billing
                                                            }
                                                            disabled={
                                                                !can.manageActivities
                                                            }
                                                            className="w-40"
                                                        >
                                                            <option value="billable">
                                                                Billable
                                                            </option>
                                                            <option value="non_billable">
                                                                Non-billable
                                                            </option>
                                                        </NativeSelect>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                <p className="text-muted-foreground">
                                    Legal Holiday is always enabled. Always
                                    non-billable activities show a locked label;
                                    for the others the project picks Billable or
                                    Non-billable.
                                </p>
                                {can.manageActivities && (
                                    <Button
                                        disabled={processing}
                                        data-test="save-activities-button"
                                    >
                                        Save activities
                                    </Button>
                                )}
                            </>
                        )}
                    </Form>
                </Section>

                {can.delete && (
                    <Section title="Delete project" tone="danger">
                        <p>
                            <b>Delete</b> hides the project: it disappears from
                            lists and the entry form, no new time can be added,
                            and its past time stays in reports. Its sub-projects
                            are hidden too.
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <ConfirmAction
                                label="Delete project"
                                variant="outline"
                                title={`Delete ${project.name}?`}
                                description="The project and its sub-projects are hidden. No new time can be added, and past time stays in reports."
                                form={ProjectController.destroy.form(
                                    project.id,
                                )}
                                testId="delete-project-button"
                            />
                            <ConfirmAction
                                label="Delete permanently"
                                disabled={!project.canDeletePermanently}
                                title={`Delete ${project.name} permanently?`}
                                description="This cannot be undone. The project, its sub-projects, assignments and activity settings are removed for good."
                                form={ProjectController.forceDestroy.form(
                                    project.id,
                                )}
                                testId="delete-project-permanently-button"
                            />
                        </div>
                        {!project.canDeletePermanently && (
                            <p className="text-muted-foreground">
                                Time has been tracked on this project, so it can
                                only be deleted (hidden), not removed
                                permanently.
                            </p>
                        )}
                    </Section>
                )}
            </div>
        </>
    );
}

ShowProject.layout = {
    breadcrumbs: [{ title: 'Projects', href: index() }],
};
