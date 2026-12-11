import { Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { CheckMark } from '@/components/overview-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as activities } from '@/routes/activities';
import { index as monthApproval } from '@/routes/month-approval';
import { create as createPerson, show as showPerson } from '@/routes/people';
import {
    create as createProject,
    show as showProject,
} from '@/routes/projects';
import { index as report } from '@/routes/report';

type Gap = { count: number; items: { id: number; name: string }[] };

export type AdminOverviewProps = {
    admin: {
        setupGaps: {
            projectsWithoutManager: Gap;
            projectsWithoutPeople: Gap;
            peopleWithoutProject: Gap;
            quietProjects: Gap;
            unusedActivities: Gap;
        };
        newPeople: Gap;
        editedEndedMonths: number;
        system: {
            pendingJobs: number;
            oldestJobMinutes: number | null;
            failedJobs: number;
            queueWarning: boolean;
            testMode: boolean;
        };
        quietDays: number;
    };
};

function Card({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="rounded-lg border bg-card shadow-xs">
            <header className="border-b px-4 py-3">
                <h2 className="font-semibold">{title}</h2>
            </header>
            {children}
        </section>
    );
}

function GapRow({
    label,
    gap,
    href,
}: {
    label: string;
    gap: Gap;
    href: (id: number) => string;
}) {
    return (
        <li className="px-4 py-3 text-sm">
            <div className="flex items-center justify-between gap-3">
                <span>{label}</span>
                {gap.count === 0 ? (
                    <CheckMark label="None" />
                ) : (
                    <Badge variant="outline">{gap.count}</Badge>
                )}
            </div>
            {gap.items.length > 0 && (
                <p className="mt-1 text-muted-foreground">
                    {gap.items.map((item, index) => (
                        <span key={item.id}>
                            {index > 0 && ', '}
                            <Link
                                href={href(item.id)}
                                className="hover:underline"
                            >
                                {item.name}
                            </Link>
                        </span>
                    ))}
                    {gap.count > gap.items.length &&
                        ` and ${gap.count - gap.items.length} more`}
                </p>
            )}
        </li>
    );
}

const project = (id: number) => showProject.url(id);
const person = (id: number) => showPerson.url(id);

export function QuickActions() {
    return (
        <div className="flex flex-wrap gap-2" data-test="quick-actions">
            <Button asChild size="sm">
                <Link href={createPerson()}>Add person</Link>
            </Button>
            <Button asChild size="sm" variant="outline">
                <Link href={createProject()}>Add project</Link>
            </Button>
            <Button asChild size="sm" variant="outline">
                <Link href={monthApproval()}>Month approval</Link>
            </Button>
            <Button asChild size="sm" variant="outline">
                <Link href={report()}>Report</Link>
            </Button>
        </div>
    );
}

export function SetupGaps({ admin }: AdminOverviewProps) {
    const { setupGaps } = admin;

    return (
        <Card title="Setup gaps">
            <ul className="divide-y" data-test="setup-gaps">
                <GapRow
                    label="Active projects without a manager"
                    gap={setupGaps.projectsWithoutManager}
                    href={project}
                />
                <GapRow
                    label="Active projects without people"
                    gap={setupGaps.projectsWithoutPeople}
                    href={project}
                />
                <GapRow
                    label="People on no project besides Internal"
                    gap={setupGaps.peopleWithoutProject}
                    href={person}
                />
                <GapRow
                    label={`Active projects with no time in ${admin.quietDays} days`}
                    gap={setupGaps.quietProjects}
                    href={project}
                />
                <li className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                    <span>Active activities enabled on no project</span>
                    {setupGaps.unusedActivities.count === 0 ? (
                        <CheckMark label="None" />
                    ) : (
                        <Link href={activities()} className="hover:underline">
                            <Badge variant="outline">
                                {setupGaps.unusedActivities.count}
                            </Badge>
                        </Link>
                    )}
                </li>
            </ul>
        </Card>
    );
}

export function PeopleQuality({ admin }: AdminOverviewProps) {
    return (
        <Card title="People and data quality">
            <ul className="divide-y" data-test="people-quality">
                <GapRow
                    label={`People added in the last ${admin.quietDays} days`}
                    gap={admin.newPeople}
                    href={person}
                />
                <li className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                    <span>
                        Edits to ended months in the last {admin.quietDays} days
                    </span>
                    <Badge variant="outline">{admin.editedEndedMonths}</Badge>
                </li>
            </ul>
        </Card>
    );
}

export function SystemHealth({ admin }: AdminOverviewProps) {
    const { system } = admin;

    return (
        <Card title="System health">
            <ul className="divide-y text-sm" data-test="system-health">
                <li className="flex items-center justify-between gap-3 px-4 py-3">
                    <span>Emails waiting in the queue</span>
                    <span className="tabular-nums">
                        {system.pendingJobs}
                        {system.oldestJobMinutes !== null &&
                            ` (oldest ${system.oldestJobMinutes} min)`}
                    </span>
                </li>
                <li className="flex items-center justify-between gap-3 px-4 py-3">
                    <span>Failed emails</span>
                    <span className="tabular-nums">{system.failedJobs}</span>
                </li>
                {system.queueWarning && (
                    <li className="flex items-start gap-3 px-4 py-3">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                        <div>
                            The email queue looks stuck. Check that the queue
                            worker is running.
                        </div>
                    </li>
                )}
                <li className="flex items-center justify-between gap-3 px-4 py-3">
                    <span>Test mode</span>
                    <Badge variant={system.testMode ? 'default' : 'outline'}>
                        {system.testMode ? 'On' : 'Off'}
                    </Badge>
                </li>
            </ul>
        </Card>
    );
}
