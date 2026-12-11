import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { index as longDays } from '@/routes/long-days';
import { index as missingTime } from '@/routes/missing-time';
import { index as monthApproval } from '@/routes/month-approval';
import { index as people } from '@/routes/people';

const tabs = [
    { title: 'People', href: people() },
    { title: 'Month approval', href: monthApproval() },
    { title: 'Missing time', href: missingTime() },
    { title: 'Long days', href: longDays() },
];

export default function PeopleTabs() {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <nav className="flex gap-1 border-b" aria-label="People sections">
            {tabs.map((tab) => {
                const active = isCurrentOrParentUrl(tab.href);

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
