import { Form, Head, Link } from '@inertiajs/react';
import ActivityController from '@/actions/App/Http/Controllers/ActivityController';
import ActivityFields from '@/components/activity-fields';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { index } from '@/routes/activities';
import { show as showProject } from '@/routes/projects';

type Props = {
    activity: {
        id: number;
        name: string;
        billability: string;
        billabilityLabel: string;
        isActive: boolean;
        isSystem: boolean;
        canDeletePermanently: boolean;
    };
    projects: { id: number; name: string; billing: string }[];
    billabilities: { value: string; label: string }[];
};

export default function ShowActivity({
    activity,
    projects,
    billabilities,
}: Props) {
    return (
        <>
            <Head title={activity.name} />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <Heading title={activity.name} />

                {activity.isSystem ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                Details{' '}
                                <Badge variant="secondary">System</Badge>
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <dl className="grid grid-cols-[10rem_1fr] gap-y-2">
                                <dt className="text-muted-foreground">Name</dt>
                                <dd>{activity.name}</dd>
                                <dt className="text-muted-foreground">
                                    Default billability
                                </dt>
                                <dd>Non-billable (locked)</dd>
                                <dt className="text-muted-foreground">
                                    Status
                                </dt>
                                <dd>Active</dd>
                                <dt className="text-muted-foreground">
                                    Enabled on
                                </dt>
                                <dd>All projects</dd>
                            </dl>
                            <p className="text-muted-foreground">
                                Legal Holiday is a system activity. Its name and
                                its non-billable setting are locked, it cannot
                                be deactivated or deleted, and it is always
                                enabled on every project.
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <Card>
                            <CardHeader>
                                <CardTitle>Details</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Form
                                    {...ActivityController.update.form(
                                        activity.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                    className="space-y-6"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <ActivityFields
                                                billabilities={billabilities}
                                                errors={errors}
                                                defaults={{
                                                    name: activity.name,
                                                    billability:
                                                        activity.billability,
                                                    isActive: activity.isActive,
                                                }}
                                            />
                                            <Button
                                                disabled={processing}
                                                data-test="save-activity-button"
                                            >
                                                Save
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Projects using it</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                {projects.length > 0 ? (
                                    <table className="w-full">
                                        <thead className="text-left text-muted-foreground">
                                            <tr>
                                                <th className="py-1 font-medium">
                                                    Project
                                                </th>
                                                <th className="py-1 font-medium">
                                                    Billing there
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {projects.map((project) => (
                                                <tr
                                                    key={project.id}
                                                    className="border-t"
                                                >
                                                    <td className="py-2">
                                                        <Link
                                                            href={showProject(
                                                                project.id,
                                                            )}
                                                            className="underline-offset-4 hover:underline"
                                                        >
                                                            {project.name}
                                                        </Link>
                                                    </td>
                                                    <td className="py-2">
                                                        {project.billing}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                ) : (
                                    <p className="text-muted-foreground">
                                        No project uses this activity yet.
                                    </p>
                                )}
                                <p className="text-muted-foreground">
                                    {projects.length} project
                                    {projects.length === 1 ? '' : 's'}.
                                    Activities are enabled per project on
                                    Project details, never here.
                                </p>
                            </CardContent>
                        </Card>

                        <Card className="border-destructive/40">
                            <CardHeader>
                                <CardTitle className="text-destructive">
                                    Deactivate or delete
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4 text-sm">
                                <p>
                                    Activities are deactivated rather than
                                    deleted: untick Active above and save.
                                    Delete permanently removes the activity for
                                    good and is offered only when no time has
                                    ever been tracked with it.
                                </p>

                                <Dialog>
                                    <DialogTrigger asChild>
                                        <Button
                                            variant="destructive"
                                            disabled={
                                                !activity.canDeletePermanently
                                            }
                                            data-test="delete-activity-button"
                                        >
                                            Delete permanently
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent>
                                        <Form
                                            {...ActivityController.destroy.form(
                                                activity.id,
                                            )}
                                        >
                                            {({ processing }) => (
                                                <>
                                                    <DialogHeader>
                                                        <DialogTitle>
                                                            Delete{' '}
                                                            {activity.name}{' '}
                                                            permanently?
                                                        </DialogTitle>
                                                        <DialogDescription>
                                                            This cannot be
                                                            undone.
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
                                                            variant="destructive"
                                                            disabled={
                                                                processing
                                                            }
                                                            data-test="confirm-delete-activity-button"
                                                        >
                                                            Delete permanently
                                                        </Button>
                                                    </DialogFooter>
                                                </>
                                            )}
                                        </Form>
                                    </DialogContent>
                                </Dialog>

                                {!activity.canDeletePermanently && (
                                    <p className="text-muted-foreground">
                                        Time has been tracked with this
                                        activity, so it can only be deactivated,
                                        not removed permanently.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </>
                )}

                <Link
                    href={index()}
                    className="inline-block text-sm text-muted-foreground underline"
                >
                    Back to activities
                </Link>
            </div>
        </>
    );
}

ShowActivity.layout = {
    breadcrumbs: [{ title: 'Activities', href: index() }],
};
