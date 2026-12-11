import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { index as auditLog } from '@/routes/audit-log';
import { index as outgoingEmails } from '@/routes/outgoing-emails';
import { edit as settings } from '@/routes/settings';

const tabs = [
    { title: 'Settings', href: settings(), exact: true },
    { title: 'Audit log', href: auditLog(), exact: false },
    { title: 'Emails', href: outgoingEmails(), exact: false },
];

export default function SettingsTabs() {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <nav className="flex gap-1 border-b" aria-label="Settings sections">
            {tabs.map((tab) => {
                const active = tab.exact
                    ? isCurrentUrl(tab.href)
                    : isCurrentOrParentUrl(tab.href);

                return (
                    <Link
                        key={tab.title}
                        href={tab.href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            '-mb-px border-b-2 px-4 py-2 text-sm font-medium',
                            active
                                ? 'border-foreground text-foreground'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {tab.title}
                    </Link>
                );
            })}
        </nav>
    );
}
