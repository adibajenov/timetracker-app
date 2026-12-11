import { Head, Link, usePage } from '@inertiajs/react';
import { SearchX, ShieldAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';
import type { Auth } from '@/types';

type Props = {
    status: 403 | 404;
    title: string;
    message: string;
};

/**
 * The "Not allowed" and "Page not found" pages. Nothing about the page that was asked for is
 * revealed; the button leads back to the Dashboard, or to Login when signed out.
 */
export default function ErrorPage({ status, title, message }: Props) {
    const { auth } = usePage<{ auth?: Auth }>().props;
    const signedIn = Boolean(auth?.user);
    const Icon = status === 403 ? ShieldAlert : SearchX;

    return (
        <>
            <Head title={title} />

            <div
                className="mx-auto flex w-full max-w-md flex-col items-center gap-4 px-4 py-16 text-center"
                data-test={`error-${status}`}
            >
                <div className="flex size-16 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                    <Icon className="size-8" />
                </div>
                <p className="text-sm font-semibold tracking-wider text-muted-foreground uppercase">
                    Error {status}
                </p>
                <h1 className="text-3xl font-bold tracking-tight">{title}</h1>
                <p className="text-muted-foreground">{message}</p>
                <Button asChild size="lg" className="mt-2">
                    <Link href={signedIn ? dashboard() : login()}>
                        {signedIn ? 'Back to the Dashboard' : 'Back to login'}
                    </Link>
                </Button>
            </div>
        </>
    );
}
