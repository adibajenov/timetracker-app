import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index } from '@/routes/projects';

type Option = { id: number; name: string };

type Props = {
    people: Option[];
    activities: Option[];
};

function CheckboxList({
    name,
    options,
    label,
    selectAll = false,
}: {
    name: string;
    options: Option[];
    label: string;
    /** Adds a "Select all" checkbox on top of the list. */
    selectAll?: boolean;
}) {
    const [selected, setSelected] = useState<number[]>([]);

    const allSelected =
        options.length > 0 && selected.length === options.length;
    const someSelected = selected.length > 0 && !allSelected;

    const toggle = (id: number, checked: boolean) =>
        setSelected((current) =>
            checked ? [...current, id] : current.filter((item) => item !== id),
        );

    return (
        <div className="grid gap-2">
            <Label>
                {label}{' '}
                <span className="font-normal text-muted-foreground">
                    (optional)
                </span>
            </Label>
            <div className="max-h-44 space-y-1 overflow-y-auto rounded-md border p-3">
                {selectAll && options.length > 0 && (
                    <label className="flex items-center gap-2 border-b pb-2 text-sm font-medium">
                        <input
                            type="checkbox"
                            checked={allSelected}
                            ref={(element) => {
                                if (element) {
                                    element.indeterminate = someSelected;
                                }
                            }}
                            onChange={(event) =>
                                setSelected(
                                    event.target.checked
                                        ? options.map((option) => option.id)
                                        : [],
                                )
                            }
                            className="size-4"
                            data-test={`select-all-${name}`}
                        />
                        Select all
                    </label>
                )}
                {options.map((option) => (
                    <label
                        key={option.id}
                        className="flex items-center gap-2 text-sm"
                    >
                        <input
                            type="checkbox"
                            name={`${name}[]`}
                            value={option.id}
                            checked={selected.includes(option.id)}
                            onChange={(event) =>
                                toggle(option.id, event.target.checked)
                            }
                            className="size-4"
                        />
                        {option.name}
                    </label>
                ))}
                {options.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Nothing to choose from yet.
                    </p>
                )}
            </div>
        </div>
    );
}

export default function CreateProject({ people, activities }: Props) {
    return (
        <>
            <Head title="Add project" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <Heading
                    title="Add project"
                    description="Sub-projects are added afterwards, on the project's details page."
                />

                <Card>
                    <CardContent>
                        <Form
                            {...ProjectController.store.form()}
                            className="space-y-9"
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
                                            autoFocus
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
                                            defaultChecked
                                            className="size-4"
                                        />
                                        Active
                                    </label>

                                    <CheckboxList
                                        name="managers"
                                        options={people}
                                        label="Managers"
                                    />
                                    <CheckboxList
                                        name="people"
                                        options={people}
                                        label="People"
                                    />

                                    <div className="grid gap-9">
                                        <div className="grid gap-2">
                                            <Label>
                                                Activities{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    (optional)
                                                </span>
                                            </Label>
                                            <div className="space-y-1 rounded-md border p-3">
                                                <label className="flex items-center gap-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        checked
                                                        disabled
                                                        className="size-4"
                                                    />
                                                    Legal Holiday{' '}
                                                    <Badge variant="secondary">
                                                        Enabled automatically
                                                    </Badge>
                                                </label>
                                            </div>
                                        </div>
                                        <CheckboxList
                                            name="activities"
                                            options={activities}
                                            label="Other activities"
                                            selectAll
                                        />
                                    </div>

                                    <div className="flex items-center gap-4">
                                        <Button
                                            disabled={processing}
                                            data-test="add-project-button"
                                        >
                                            Add project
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

CreateProject.layout = {
    breadcrumbs: [
        { title: 'Projects', href: index() },
        { title: 'Add project', href: create() },
    ],
};
