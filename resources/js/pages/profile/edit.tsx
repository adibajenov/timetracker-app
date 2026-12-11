import { Form, Head, router, usePage } from '@inertiajs/react';
import { useRef } from 'react';
import PasswordController from '@/actions/App/Http/Controllers/PasswordController';
import ProfileController from '@/actions/App/Http/Controllers/ProfileController';
import ProfilePhotoController from '@/actions/App/Http/Controllers/ProfilePhotoController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/hooks/use-initials';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';
import { NativeSelect } from '@/components/ui/native-select';
import { useAppearance, type Appearance } from '@/hooks/use-appearance';

type PageProps = {
    auth: Auth;
    errors: Record<string, string>;
};

const roleLabel = (role: string): string =>
    role.charAt(0).toUpperCase() + role.slice(1);

type AssignedProject = { name: string; isManager: boolean };

export default function Profile({
    passwordRules,
    projects,
}: {
    passwordRules: string;
    projects: AssignedProject[];
}) {
    const { auth, errors: pageErrors } = usePage<PageProps>().props;
    const { user } = auth;
    const getInitials = useInitials();
    const { appearance, updateAppearance } = useAppearance();
    const managed = projects
        .filter((project) => project.isManager)
        .map((project) => project.name);
    const photoInput = useRef<HTMLInputElement>(null);

    const uploadPhoto = (file: File | undefined) => {
        if (!file) {
            return;
        }

        router.post(
            ProfilePhotoController.store.url(),
            { photo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => {
                    if (photoInput.current) {
                        photoInput.current.value = '';
                    }
                },
            },
        );
    };

    return (
        <>
            <Head title="My profile" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <Heading
                    title="My profile"
                    description="Manage your picture, login details and password"
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Profile picture (optional)</CardTitle>
                    </CardHeader>
                    <CardContent className="flex items-center gap-6">
                        <Avatar className="size-20 overflow-hidden rounded-full">
                            <AvatarImage
                                className="object-cover"
                                src={user.profile_photo_url ?? undefined}
                                alt={user.name}
                            />
                            <AvatarFallback className="bg-neutral-200 text-xl text-black dark:bg-neutral-700 dark:text-white">
                                {getInitials(user.name)}
                            </AvatarFallback>
                        </Avatar>

                        <div className="space-y-2">
                            <div className="flex gap-2">
                                <input
                                    ref={photoInput}
                                    type="file"
                                    name="photo"
                                    accept="image/jpeg,image/png,image/webp"
                                    className="sr-only"
                                    data-test="profile-photo-input"
                                    onChange={(event) =>
                                        uploadPhoto(event.target.files?.[0])
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => photoInput.current?.click()}
                                >
                                    Upload picture
                                </Button>
                                {user.profile_photo_url && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        data-test="remove-photo-button"
                                        onClick={() =>
                                            router.delete(
                                                ProfilePhotoController.destroy.url(),
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Remove picture
                                    </Button>
                                )}
                            </div>
                            <p className="text-sm text-muted-foreground">
                                JPG, PNG or WebP, up to 2 MB. Shown as a square
                                crop. Saved as soon as you choose a file.
                            </p>
                            <InputError message={pageErrors.photo} />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Profile details</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...ProfileController.update.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess={['current_password']}
                            className="space-y-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            defaultValue={user.name}
                                            required
                                            autoComplete="name"
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="email">Email</Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            name="email"
                                            defaultValue={user.email}
                                            required
                                            autoComplete="username"
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            This is your login. Changing it asks
                                            for your current password.
                                        </p>
                                        <InputError message={errors.email} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="email_current_password">
                                            Current password
                                        </Label>
                                        <PasswordInput
                                            id="email_current_password"
                                            name="current_password"
                                            autoComplete="current-password"
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            Only needed when you change your
                                            email.
                                        </p>
                                        <InputError
                                            message={errors.current_password}
                                        />
                                    </div>

                                    <Button
                                        disabled={processing}
                                        data-test="update-profile-button"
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
                        <CardTitle>Change password</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...PasswordController.update.form()}
                            options={{ preserveScroll: true }}
                            resetOnError={[
                                'password',
                                'password_confirmation',
                                'current_password',
                            ]}
                            resetOnSuccess
                            className="space-y-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="current_password">
                                            Current password
                                        </Label>
                                        <PasswordInput
                                            id="current_password"
                                            name="current_password"
                                            required
                                            autoComplete="current-password"
                                        />
                                        <InputError
                                            message={errors.current_password}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="password">
                                            New password
                                        </Label>
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            required
                                            minLength={8}
                                            autoComplete="new-password"
                                            passwordrules={passwordRules}
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            At least 8 characters.
                                        </p>
                                        <InputError message={errors.password} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="password_confirmation">
                                            Confirm new password
                                        </Label>
                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                            passwordrules={passwordRules}
                                        />
                                        <InputError
                                            message={
                                                errors.password_confirmation
                                            }
                                        />
                                    </div>

                                    <Button
                                        disabled={processing}
                                        data-test="update-password-button"
                                    >
                                        Change password
                                    </Button>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Appearance</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2">
                        <NativeSelect
                            aria-label="Appearance"
                            value={appearance}
                            onChange={(event) =>
                                updateAppearance(
                                    event.target.value as Appearance,
                                )
                            }
                            className="w-48"
                            data-test="appearance-select"
                        >
                            <option value="light">Light</option>
                            <option value="dark">Dark</option>
                            <option value="system">Same as my device</option>
                        </NativeSelect>
                        <p className="text-sm text-muted-foreground">
                            Light is the default. This is saved in this browser.
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Account information</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <dl className="grid grid-cols-[7rem_1fr] gap-2 text-sm">
                            <dt className="text-muted-foreground">Role</dt>
                            <dd data-test="profile-role">
                                {roleLabel(user.role)}
                            </dd>
                            {managed.length > 0 && (
                                <>
                                    <dt className="text-muted-foreground">
                                        Manager of
                                    </dt>
                                    <dd data-test="profile-managed-projects">
                                        {managed.join(', ')}
                                    </dd>
                                </>
                            )}
                            <dt className="text-muted-foreground">Projects</dt>
                            <dd data-test="profile-projects">
                                {projects
                                    .map((project) => project.name)
                                    .join(', ')}
                            </dd>
                        </dl>
                        <p className="text-sm text-muted-foreground">
                            Read-only. Your role, the projects you manage and
                            your project assignments are changed by an Admin or
                            the relevant Manager.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'My profile',
            href: edit(),
        },
    ],
};
