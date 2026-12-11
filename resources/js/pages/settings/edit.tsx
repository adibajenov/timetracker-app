import { Form, Head, router, usePage } from '@inertiajs/react';
import SettingsController from '@/actions/App/Http/Controllers/SettingsController';
import SettingsResetDatabaseController from '@/actions/App/Http/Controllers/SettingsResetDatabaseController';
import SettingsTestModeController from '@/actions/App/Http/Controllers/SettingsTestModeController';
import SettingsTestEmailController from '@/actions/App/Http/Controllers/SettingsTestEmailController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import SettingsTabs from '@/components/settings-tabs';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/settings';

type Props = {
    settings: {
        high_daily_hours_threshold: number;
        test_mode: boolean;
    };
    canResetDatabase: boolean;
    lastChange: { by: string | null; at: string } | null;
};

export default function Settings({
    settings,
    canResetDatabase,
    lastChange,
}: Props) {
    const { auth } = usePage<{ auth: { user: { email: string } } }>().props;

    return (
        <>
            <Head title="Settings" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <SettingsTabs />

                <Heading
                    title="Settings"
                    description="Application-wide settings. Changes apply to everyone straight away."
                />

                <Card>
                    <CardContent className="space-y-6">
                        <Form
                            {...SettingsController.update.form()}
                            options={{ preserveScroll: true }}
                            className="space-y-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="high_daily_hours_threshold">
                                            High daily hours warning
                                        </Label>
                                        <Input
                                            id="high_daily_hours_threshold"
                                            name="high_daily_hours_threshold"
                                            type="number"
                                            min={1}
                                            max={24}
                                            step={1}
                                            required
                                            defaultValue={
                                                settings.high_daily_hours_threshold
                                            }
                                            className="max-w-[120px]"
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            Hours per day above which the
                                            Timesheet shows a warning. It is a
                                            warning only and never blocks
                                            saving. Whole number from 1 to 24.
                                        </p>
                                        <InputError
                                            message={
                                                errors.high_daily_hours_threshold
                                            }
                                        />
                                    </div>

                                    <Button
                                        disabled={processing}
                                        data-test="save-settings-button"
                                    >
                                        Save
                                    </Button>
                                </>
                            )}
                        </Form>

                        <p
                            className="text-sm text-muted-foreground"
                            data-test="last-change"
                        >
                            {lastChange
                                ? `Last changed by ${lastChange.by ?? 'someone'} on ${lastChange.at}.`
                                : 'Not changed yet.'}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <h2 className="font-semibold">Test mode</h2>
                                <p className="text-sm text-muted-foreground">
                                    Turn this on while trying the application
                                    out. It starts On.
                                </p>
                            </div>
                            <div
                                role="radiogroup"
                                aria-label="Test mode"
                                className="inline-flex rounded-full border bg-muted p-1"
                                data-test="test-mode"
                            >
                                {[
                                    { label: 'Off', value: false },
                                    { label: 'On', value: true },
                                ].map((option) => (
                                    <label
                                        key={option.label}
                                        className="relative cursor-pointer"
                                    >
                                        <input
                                            type="radio"
                                            name="test_mode"
                                            className="peer sr-only"
                                            checked={
                                                settings.test_mode ===
                                                option.value
                                            }
                                            onChange={() =>
                                                router.put(
                                                    SettingsTestModeController.url(),
                                                    { enabled: option.value },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        />
                                        <span className="block rounded-full px-5 py-1.5 text-sm font-medium text-muted-foreground transition-colors peer-checked:bg-primary peer-checked:text-primary-foreground peer-checked:shadow-xs peer-focus-visible:ring-2 peer-focus-visible:ring-ring">
                                            {option.label}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent>
                        <Form
                            {...SettingsTestEmailController.form()}
                            options={{ preserveScroll: true }}
                            className="space-y-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="test_email">
                                            Test email
                                        </Label>
                                        <Input
                                            id="test_email"
                                            name="email"
                                            type="email"
                                            required
                                            defaultValue={auth.user.email}
                                            className="max-w-sm"
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            Sends one test message to this
                                            address, to check that email
                                            delivery works. Nothing is saved.
                                        </p>
                                        <InputError message={errors.email} />
                                    </div>

                                    <Button
                                        disabled={processing}
                                        data-test="send-test-email-button"
                                    >
                                        Send
                                    </Button>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                {canResetDatabase && (
                    <Card className="border-destructive/50">
                        <CardContent className="space-y-3">
                            <div>
                                <h2 className="font-semibold text-destructive">
                                    Reset database
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Deletes every person except you, every
                                    project except Internal, the activities that
                                    are not used by Internal, and all time
                                    entries, approvals and history. Only the
                                    Owner can do this. It cannot be undone.
                                </p>
                            </div>

                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button
                                        variant="destructive"
                                        data-test="reset-database-button"
                                    >
                                        Reset database…
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <Form
                                        {...SettingsResetDatabaseController.form()}
                                    >
                                        {({ processing }) => (
                                            <>
                                                <DialogHeader>
                                                    <DialogTitle>
                                                        Are you sure?
                                                    </DialogTitle>
                                                    <DialogDescription>
                                                        This permanently deletes
                                                        every person except you,
                                                        every project except
                                                        Internal, their
                                                        activities and all time
                                                        entries. This cannot be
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
                                                        disabled={processing}
                                                        data-test="confirm-reset-database-button"
                                                    >
                                                        Yes, reset database
                                                    </Button>
                                                </DialogFooter>
                                            </>
                                        )}
                                    </Form>
                                </DialogContent>
                            </Dialog>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [
        {
            title: 'Settings',
            href: edit(),
        },
    ],
};
