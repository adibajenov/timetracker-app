import { Form, Head, Link } from '@inertiajs/react';
import SubProjectController from '@/actions/App/Http/Controllers/SubProjectController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show } from '@/routes/projects';

type Props = {
    project: { id: number; name: string };
    subProject: { id: number; name: string; isActive: boolean };
};

export default function SubProject({ project, subProject }: Props) {
    return (
        <>
            <Head title={subProject.name} />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <Link
                    href={show(project.id)}
                    className="text-sm text-muted-foreground underline"
                >
                    ← {project.name}
                </Link>

                <Heading title={subProject.name} />

                <Card>
                    <CardContent className="space-y-4">
                        <Form
                            {...SubProjectController.update.form([
                                project.id,
                                subProject.id,
                            ])}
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
                                            defaultValue={subProject.name}
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <label className="flex items-center gap-2 text-sm font-medium">
                                        <input
                                            type="hidden"
                                            name="is_active"
                                            value="0"
                                        />
                                        <input
                                            type="checkbox"
                                            name="is_active"
                                            value="1"
                                            defaultChecked={subProject.isActive}
                                            className="size-4"
                                        />
                                        Active
                                    </label>

                                    <Button
                                        disabled={processing}
                                        data-test="save-sub-project-button"
                                    >
                                        Save
                                    </Button>
                                </>
                            )}
                        </Form>
                        <p className="text-sm text-muted-foreground">
                            A sub-project has only a name and an Active switch.
                            It has no managers or people of its own (everyone on{' '}
                            {project.name} can use it) and it uses the parent
                            project's enabled activities.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

SubProject.layout = {
    breadcrumbs: [{ title: 'Projects', href: index() }],
};
