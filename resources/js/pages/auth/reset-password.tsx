import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { request, update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    linkValid: boolean;
    passwordRules: string;
    submitUrl?: string | null;
};

export default function ResetPassword({
    token,
    email,
    linkValid,
    passwordRules,
    submitUrl = null,
}: Props) {
    if (!linkValid) {
        return (
            <>
                <Head title="Link not valid" />

                <div className="space-y-6">
                    <div
                        role="alert"
                        className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-200/10 dark:bg-red-700/10 dark:text-red-200"
                    >
                        This link has expired, was already used or is invalid.
                    </div>

                    <Button className="w-full" asChild>
                        <Link href={request()}>Request a new link</Link>
                    </Button>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Reset password" />

            <Form
                {...(submitUrl
                    ? { action: submitUrl, method: 'post' as const }
                    : update.form())}
                transform={(data) =>
                    submitUrl ? data : { ...data, token, email }
                }
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="username"
                                value={email}
                                className="mt-1 block w-full"
                                readOnly
                            />
                            <InputError
                                message={errors.email}
                                className="mt-2"
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">New password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                minLength={8}
                                autoComplete="new-password"
                                className="mt-1 block w-full"
                                autoFocus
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
                                className="mt-1 block w-full"
                                passwordrules={passwordRules}
                            />
                            <InputError
                                message={errors.password_confirmation}
                                className="mt-2"
                            />
                        </div>

                        <Button
                            type="submit"
                            className="mt-4 w-full"
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            {submitUrl ? 'Set password' : 'Reset password'}
                        </Button>

                        <div className="text-center text-sm">
                            <TextLink href={login()}>Back to login</TextLink>
                        </div>
                    </div>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Reset password',
    description: 'Choose a new password for your account.',
};
