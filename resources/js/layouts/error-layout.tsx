import { usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import type { Auth } from '@/types';

/**
 * Error pages keep the normal menu for signed-in people and use the centred layout for visitors.
 */
export default function ErrorLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const { auth } = usePage<{ auth?: Auth }>().props;

    if (auth?.user) {
        return <AppLayout>{children}</AppLayout>;
    }

    return <AuthLayout>{children}</AuthLayout>;
}
