import { Head, Link } from '@inertiajs/react';
import EmailStatus from '@/components/email-status';
import SettingsTabs from '@/components/settings-tabs';
import { Card, CardContent } from '@/components/ui/card';
import { index } from '@/routes/outgoing-emails';

type Props = {
    email: {
        subject: string;
        created: string;
        to: string;
        cc: string | null;
        bcc: string | null;
        status: string;
        errors: number;
        errorDetails: string | null;
        html: string;
    };
};

export default function OutgoingEmail({ email }: Props) {
    return (
        <>
            <Head title={email.subject} />

            <div className="mx-auto w-full max-w-4xl space-y-6 p-4">
                <SettingsTabs />

                <Link
                    href={index()}
                    className="inline-block text-sm text-muted-foreground underline underline-offset-4"
                >
                    ← Emails
                </Link>

                <h1 className="text-2xl font-bold tracking-tight">
                    {email.subject}
                </h1>

                <Card>
                    <CardContent className="space-y-6">
                        <dl className="grid grid-cols-[6rem_1fr] gap-2 text-sm">
                            <dt className="text-muted-foreground">Status</dt>
                            <dd>
                                <EmailStatus status={email.status} />
                                {email.errors > 0 && (
                                    <span className="ml-2 text-muted-foreground">
                                        {email.errors} failed attempt
                                        {email.errors === 1 ? '' : 's'}
                                    </span>
                                )}
                            </dd>
                            <dt className="text-muted-foreground">Created</dt>
                            <dd>{email.created}</dd>
                            <dt className="text-muted-foreground">To</dt>
                            <dd>{email.to}</dd>
                            {email.cc && (
                                <>
                                    <dt className="text-muted-foreground">
                                        Cc
                                    </dt>
                                    <dd>{email.cc}</dd>
                                </>
                            )}
                            {email.bcc && (
                                <>
                                    <dt className="text-muted-foreground">
                                        Bcc
                                    </dt>
                                    <dd>{email.bcc}</dd>
                                </>
                            )}
                        </dl>

                        {email.errorDetails && (
                            <div>
                                <h2 className="mb-2 text-sm font-medium">
                                    Last error
                                </h2>
                                <pre
                                    className="overflow-x-auto rounded-md bg-muted p-3 text-xs whitespace-pre-wrap"
                                    data-test="error-details"
                                >
                                    {email.errorDetails}
                                </pre>
                            </div>
                        )}

                        <div>
                            <h2 className="mb-2 text-sm font-medium">
                                Preview
                            </h2>
                            <iframe
                                title="Email preview"
                                sandbox=""
                                srcDoc={email.html}
                                className="h-[32rem] w-full rounded-md border bg-white"
                                data-test="email-preview"
                            />
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

OutgoingEmail.layout = {
    breadcrumbs: [
        {
            title: 'Emails',
            href: index(),
        },
    ],
};
