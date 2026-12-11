import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

const sets = {
    admin: [
        { title: 'My time', value: 'my-time' },
        { title: 'Administration', value: 'administration' },
    ],
    manager: [
        { title: 'My time', value: 'my-time' },
        { title: 'My projects', value: 'my-projects' },
    ],
} as const;

export default function DashboardTabs({
    set,
    current,
}: {
    set: keyof typeof sets;
    current: string;
}) {
    return (
        <nav
            className="inline-flex gap-1 rounded-lg bg-primary/15 p-1 ring-1 ring-primary/30"
            aria-label="Dashboard sections"
        >
            {sets[set].map((tab) => (
                <Link
                    key={tab.value}
                    href={dashboard.url({ query: { tab: tab.value } })}
                    aria-current={current === tab.value ? 'page' : undefined}
                    className={cn(
                        'rounded-md px-5 py-2 text-sm font-semibold transition-colors',
                        current === tab.value
                            ? 'bg-primary text-primary-foreground shadow-sm'
                            : 'text-foreground/70 hover:bg-primary/15 hover:text-foreground',
                    )}
                    data-test={`tab-${tab.value}`}
                >
                    {tab.title}
                </Link>
            ))}
        </nav>
    );
}
