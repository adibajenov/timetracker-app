import { Form, Head, Link } from '@inertiajs/react';
import ActivityController from '@/actions/App/Http/Controllers/ActivityController';
import ActivityFields from '@/components/activity-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { create, index } from '@/routes/activities';

type Props = {
    billabilities: { value: string; label: string }[];
};

export default function CreateActivity({ billabilities }: Props) {
    return (
        <>
            <Head title="Add activity" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <Heading
                    title="Add activity"
                    description="A new activity is not available on any project until a manager or Admin enables it on that project."
                />

                <Card>
                    <CardContent>
                        <Form
                            {...ActivityController.store.form()}
                            className="space-y-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <ActivityFields
                                        billabilities={billabilities}
                                        errors={errors}
                                    />

                                    <div className="flex items-center gap-4">
                                        <Button
                                            disabled={processing}
                                            data-test="add-activity-button"
                                        >
                                            Add activity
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

CreateActivity.layout = {
    breadcrumbs: [
        { title: 'Activities', href: index() },
        { title: 'Add activity', href: create() },
    ],
};
