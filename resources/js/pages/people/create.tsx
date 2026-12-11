import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import PersonController from '@/actions/App/Http/Controllers/PersonController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { create, index } from '@/routes/people';

type Props = {
    projects: { id: number; name: string }[];
};

type Row = { key: number; projectId: string; isManager: boolean };

export default function CreatePerson({ projects }: Props) {
    const [rows, setRows] = useState<Row[]>([]);

    const addRow = () =>
        setRows((current) => [
            ...current,
            {
                key: Date.now() + current.length,
                projectId: String(projects[0]?.id ?? ''),
                isManager: false,
            },
        ]);

    const change = (key: number, changes: Partial<Row>) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, ...changes } : row,
            ),
        );

    return (
        <>
            <Head title="Add person" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <Heading
                    title="Add person"
                    description="The person receives an email invitation with a link to set their password, valid for 7 days."
                />

                <Card>
                    <CardContent>
                        <Form
                            {...PersonController.store.form()}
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
                                            autoFocus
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
                                        />
                                        <InputError message={errors.email} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="role">Role</Label>
                                        <NativeSelect
                                            id="role"
                                            name="role"
                                            defaultValue="user"
                                            className="w-48"
                                        >
                                            <option value="user">User</option>
                                            <option value="admin">Admin</option>
                                        </NativeSelect>
                                        <p className="text-sm text-muted-foreground">
                                            Manager is not a role here: tick
                                            Manager on a project below to make
                                            the person a manager of that
                                            project. An Admin can also be a
                                            manager.
                                        </p>
                                        <InputError message={errors.role} />
                                    </div>

                                    <div className="space-y-2">
                                        <h2 className="text-base font-medium">
                                            Project assignments{' '}
                                            <span className="text-sm font-normal text-muted-foreground">
                                                (optional)
                                            </span>
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            Projects only; the person can use
                                            all sub-projects. Internal is added
                                            automatically.
                                        </p>
                                        {rows.map((row, index) => (
                                            <div
                                                key={row.key}
                                                className="flex flex-wrap items-center gap-3"
                                            >
                                                <NativeSelect
                                                    name={`assignments[${index}][project_id]`}
                                                    aria-label="Project"
                                                    value={row.projectId}
                                                    onChange={(event) =>
                                                        change(row.key, {
                                                            projectId:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                    className="w-60"
                                                >
                                                    {projects.map((project) => (
                                                        <option
                                                            key={project.id}
                                                            value={project.id}
                                                        >
                                                            {project.name}
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                                <input
                                                    type="hidden"
                                                    name={`assignments[${index}][is_manager]`}
                                                    value={
                                                        row.isManager
                                                            ? '1'
                                                            : '0'
                                                    }
                                                />
                                                <label className="flex items-center gap-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        checked={row.isManager}
                                                        onChange={(event) =>
                                                            change(row.key, {
                                                                isManager:
                                                                    event.target
                                                                        .checked,
                                                            })
                                                        }
                                                        className="size-4"
                                                    />
                                                    Manager
                                                </label>
                                                <Button
                                                    type="button"
                                                    variant="link"
                                                    size="sm"
                                                    onClick={() =>
                                                        setRows((current) =>
                                                            current.filter(
                                                                (item) =>
                                                                    item.key !==
                                                                    row.key,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    Remove
                                                </Button>
                                            </div>
                                        ))}
                                        <InputError
                                            message={
                                                errors['assignments'] ??
                                                Object.entries(errors).find(
                                                    ([key]) =>
                                                        key.startsWith(
                                                            'assignments.',
                                                        ),
                                                )?.[1]
                                            }
                                        />
                                        {projects.length > rows.length && (
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                size="sm"
                                                onClick={addRow}
                                                data-test="add-assignment-row"
                                            >
                                                Add a project
                                            </Button>
                                        )}
                                    </div>

                                    <div className="flex items-center gap-4">
                                        <Button
                                            disabled={processing}
                                            data-test="add-person-submit"
                                        >
                                            Add person
                                        </Button>
                                        <Link
                                            href={index()}
                                            className="text-sm text-muted-foreground underline"
                                        >
                                            Cancel
                                        </Link>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

CreatePerson.layout = {
    breadcrumbs: [
        { title: 'People', href: index() },
        { title: 'Add person', href: create() },
    ],
};
