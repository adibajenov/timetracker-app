import { Form, Head, Link } from '@inertiajs/react';
import PersonAssignmentController from '@/actions/App/Http/Controllers/PersonAssignmentController';
import PersonController from '@/actions/App/Http/Controllers/PersonController';
import ConfirmAction from '@/components/confirm-action';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { useInitials } from '@/hooks/use-initials';
import { show as reviewMonth } from '@/routes/month-approval';
import { index } from '@/routes/people';

type Props = {
    person: {
        id: number;
        name: string;
        email: string;
        photoUrl: string | null;
        role: string;
        canDeletePermanently: boolean;
    };
    can: {
        update: boolean;
        sendInvitation: boolean;
        delete: boolean;
        setManagerFlag: boolean;
    };
    assignments: {
        id: number;
        name: string;
        isSystem: boolean;
        isManager: boolean;
        canRemove: boolean;
    }[];
    projectsToAdd: { id: number; name: string }[];
    months: {
        label: string;
        month: string;
        status: 'in_progress' | 'open' | 'approved' | 'not_required';
        canReview: boolean;
    }[];
};

const roleLabel = (role: string): string =>
    role.charAt(0).toUpperCase() + role.slice(1);

function Section({
    title,
    children,
    tone,
}: {
    title: string;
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

export default function ShowPerson({
    person,
    can,
    assignments,
    projectsToAdd,
    months,
}: Props) {
    const getInitials = useInitials();
    const isOwner = person.role === 'owner';

    return (
        <>
            <Head title={person.name} />

            <div className="mx-auto w-full max-w-3xl space-y-6 p-4">
                <Link
                    href={index()}
                    className="text-sm text-muted-foreground underline"
                >
                    ← People
                </Link>

                <div className="flex items-center gap-4">
                    <Avatar className="h-14 w-14 overflow-hidden rounded-full">
                        <AvatarImage
                            className="object-cover"
                            src={person.photoUrl ?? undefined}
                            alt={person.name}
                        />
                        <AvatarFallback className="bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                            {getInitials(person.name)}
                        </AvatarFallback>
                    </Avatar>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            {person.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {roleLabel(person.role)} · {person.email}
                        </p>
                    </div>
                </div>

                <Section title="Details">
                    <Form
                        {...PersonController.update.form(person.id)}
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
                                        defaultValue={person.name}
                                        disabled={!can.update}
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="email">Email</Label>
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        required
                                        defaultValue={person.email}
                                        disabled={!can.update}
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="role">Role</Label>
                                    {isOwner ? (
                                        <>
                                            <p>Owner</p>
                                            <p className="text-muted-foreground">
                                                The Owner role cannot be
                                                changed: there is a single Owner
                                                account.
                                            </p>
                                        </>
                                    ) : (
                                        <>
                                            <NativeSelect
                                                id="role"
                                                name="role"
                                                defaultValue={person.role}
                                                disabled={!can.update}
                                                className="w-48"
                                            >
                                                <option value="user">
                                                    User
                                                </option>
                                                <option value="admin">
                                                    Admin
                                                </option>
                                            </NativeSelect>
                                            <p className="text-muted-foreground">
                                                The Owner role cannot be
                                                assigned: there is a single
                                                Owner account. Manager is set
                                                per project below, so a person
                                                can be an Admin and a Manager at
                                                the same time.
                                            </p>
                                        </>
                                    )}
                                    <InputError message={errors.role} />
                                </div>

                                {isOwner && (
                                    <input
                                        type="hidden"
                                        name="role"
                                        value="admin"
                                    />
                                )}

                                {can.update && (
                                    <Button
                                        disabled={processing}
                                        data-test="save-person-button"
                                    >
                                        Save
                                    </Button>
                                )}
                            </>
                        )}
                    </Form>

                    {can.sendInvitation && (
                        <Form
                            {...PersonController.sendInvitation.form(person.id)}
                        >
                            {({ processing }) => (
                                <Button
                                    variant="secondary"
                                    disabled={processing}
                                    data-test="send-invitation-button"
                                >
                                    Send password setup link
                                </Button>
                            )}
                        </Form>
                    )}

                    <p className="text-muted-foreground">
                        The profile picture can only be changed by the person
                        themselves, on My profile.
                    </p>
                </Section>

                <Section title="Project assignments">
                    <p className="text-muted-foreground">
                        Assignment is at project level: the person can use all
                        of a project's sub-projects. The Manager flag makes the
                        person a manager of that project.
                    </p>
                    <table className="w-full">
                        <thead className="text-left text-muted-foreground">
                            <tr>
                                <th className="py-1 font-medium">Project</th>
                                <th className="py-1 font-medium">Manager</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody data-test="assignments">
                            {assignments.map((assignment) => (
                                <tr key={assignment.id} className="border-t">
                                    <td className="py-2">
                                        {assignment.name}{' '}
                                        {assignment.isSystem && (
                                            <Badge variant="secondary">
                                                System
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="py-2">
                                        {assignment.isSystem ? (
                                            '–'
                                        ) : can.setManagerFlag ? (
                                            <Form
                                                {...PersonAssignmentController.update.form(
                                                    [person.id, assignment.id],
                                                )}
                                                options={{
                                                    preserveScroll: true,
                                                }}
                                            >
                                                {({ processing }) => (
                                                    <>
                                                        <input
                                                            type="hidden"
                                                            name="is_manager"
                                                            value={
                                                                assignment.isManager
                                                                    ? '0'
                                                                    : '1'
                                                            }
                                                        />
                                                        <Button
                                                            variant="link"
                                                            size="sm"
                                                            disabled={
                                                                processing
                                                            }
                                                            className="px-0"
                                                        >
                                                            {assignment.isManager
                                                                ? 'Manager · remove flag'
                                                                : 'Make manager'}
                                                        </Button>
                                                    </>
                                                )}
                                            </Form>
                                        ) : assignment.isManager ? (
                                            <Badge variant="secondary">
                                                Manager
                                            </Badge>
                                        ) : (
                                            '–'
                                        )}
                                    </td>
                                    <td className="py-2 text-right">
                                        {assignment.isSystem ? (
                                            <span className="text-muted-foreground">
                                                Always assigned
                                            </span>
                                        ) : (
                                            assignment.canRemove && (
                                                <ConfirmAction
                                                    label="Remove"
                                                    variant="link"
                                                    size="sm"
                                                    title={`Remove ${person.name} from ${assignment.name}?`}
                                                    description="They can no longer record time on this project."
                                                    form={PersonAssignmentController.destroy.form(
                                                        [
                                                            person.id,
                                                            assignment.id,
                                                        ],
                                                    )}
                                                />
                                            )
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {projectsToAdd.length > 0 && (
                        <Form
                            {...PersonAssignmentController.store.form(
                                person.id,
                            )}
                            className="flex flex-wrap items-center gap-3"
                        >
                            {({ processing }) => (
                                <>
                                    <NativeSelect
                                        name="project_id"
                                        aria-label="Project to add"
                                        className="w-60"
                                    >
                                        {projectsToAdd.map((project) => (
                                            <option
                                                key={project.id}
                                                value={project.id}
                                            >
                                                {project.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    {can.setManagerFlag && (
                                        <label className="flex items-center gap-2">
                                            <input
                                                type="hidden"
                                                name="is_manager"
                                                value="0"
                                            />
                                            <input
                                                type="checkbox"
                                                name="is_manager"
                                                value="1"
                                                className="size-4"
                                            />
                                            Manager
                                        </label>
                                    )}
                                    <Button
                                        variant="secondary"
                                        disabled={processing}
                                        data-test="add-assignment-button"
                                    >
                                        Add assignment
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </Section>

                <Section title="Month status">
                    <table className="w-full">
                        <thead className="text-left text-muted-foreground">
                            <tr>
                                <th className="py-1 font-medium">Month</th>
                                <th className="py-1 font-medium">Status</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody data-test="months">
                            {months.map((month) => (
                                <tr key={month.month} className="border-t">
                                    <td className="py-2">{month.label}</td>
                                    <td className="py-2">
                                        {month.status === 'not_required' ? (
                                            <Badge variant="outline">
                                                Not needed
                                            </Badge>
                                        ) : month.status === 'in_progress' ? (
                                            <Badge variant="outline">
                                                In progress
                                            </Badge>
                                        ) : month.status === 'approved' ? (
                                            <Badge>Approved</Badge>
                                        ) : (
                                            <Badge variant="outline">
                                                Pending
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="py-2 text-right">
                                        {month.status === 'not_required' ? (
                                            <span className="text-muted-foreground">
                                                The Owner's time is not approved
                                            </span>
                                        ) : month.status === 'in_progress' ? (
                                            <span className="text-muted-foreground">
                                                Cannot be approved yet
                                            </span>
                                        ) : (
                                            month.canReview && (
                                                <Link
                                                    href={reviewMonth([
                                                        person.id,
                                                        month.month,
                                                    ])}
                                                    className="underline-offset-4 hover:underline"
                                                >
                                                    Go to Month approval
                                                </Link>
                                            )
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Section>

                {can.delete && (
                    <Section title="Delete person" tone="danger">
                        <p>
                            Only the Owner can delete a person. <b>Delete</b>{' '}
                            hides the person: they can no longer sign in and
                            disappear from lists and pickers, while their past
                            time stays in history and reports.
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <ConfirmAction
                                label="Delete person"
                                variant="outline"
                                title={`Delete ${person.name}?`}
                                description="This person will no longer be able to sign in. Their past time stays in history and reports."
                                form={PersonController.destroy.form(person.id)}
                                testId="delete-person-button"
                            />
                            <ConfirmAction
                                label="Delete permanently"
                                disabled={!person.canDeletePermanently}
                                title={`Delete ${person.name} permanently?`}
                                description="This cannot be undone. Their email becomes free to use again."
                                form={PersonController.forceDestroy.form(
                                    person.id,
                                )}
                                testId="delete-person-permanently-button"
                            />
                        </div>
                        {!person.canDeletePermanently && (
                            <p className="text-muted-foreground">
                                Time has been logged for this person, so they
                                can only be deleted (hidden), not removed
                                permanently.
                            </p>
                        )}
                    </Section>
                )}
            </div>
        </>
    );
}

ShowPerson.layout = {
    breadcrumbs: [{ title: 'People', href: index() }],
};
