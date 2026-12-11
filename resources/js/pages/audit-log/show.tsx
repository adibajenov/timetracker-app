import { Head, Link } from '@inertiajs/react';
import SettingsTabs from '@/components/settings-tabs';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { index } from '@/routes/audit-log';

type Row = {
    label: string;
    before: string | null;
    after: string | null;
    changed: boolean;
};

type Props = {
    entry: {
        action: string;
        when: string;
        who: string;
        subject: string;
        hasBefore: boolean;
        hasAfter: boolean;
        rows: Row[];
    };
};

function Side({
    title,
    rows,
    side,
}: {
    title: string;
    rows: Row[];
    side: 'before' | 'after';
}) {
    return (
        <div className="min-w-0 flex-1" data-test={`side-${side}`}>
            <h3 className="mb-2 text-sm font-medium">{title}</h3>
            <table className="w-full text-sm">
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.label} className="border-t">
                            <td className="w-1/3 py-2 pr-4 text-muted-foreground">
                                {row.label}
                            </td>
                            <td
                                className={cn(
                                    'py-2',
                                    row.changed &&
                                        'rounded bg-amber-100 px-2 font-medium dark:bg-amber-500/20',
                                )}
                                data-changed={row.changed || undefined}
                            >
                                {row[side]}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function AuditLogEntry({ entry }: Props) {
    return (
        <>
            <Head title={entry.action} />

            <div className="mx-auto w-full max-w-4xl space-y-6 p-4">
                <SettingsTabs />

                <Link
                    href={index()}
                    className="inline-block text-sm text-muted-foreground underline underline-offset-4"
                >
                    ← Audit log
                </Link>

                <h1 className="text-2xl font-bold tracking-tight">
                    {entry.action}
                </h1>

                <Card>
                    <CardContent className="space-y-6">
                        <dl className="grid grid-cols-[6rem_1fr] gap-2 text-sm">
                            <dt className="text-muted-foreground">When</dt>
                            <dd>{entry.when}</dd>
                            <dt className="text-muted-foreground">Who</dt>
                            <dd>{entry.who}</dd>
                            <dt className="text-muted-foreground">Subject</dt>
                            <dd>{entry.subject}</dd>
                        </dl>

                        {entry.rows.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No values were recorded for this entry.
                            </p>
                        ) : (
                            <div className="flex flex-col gap-6 md:flex-row">
                                {entry.hasBefore && (
                                    <Side
                                        title="Before"
                                        rows={entry.rows}
                                        side="before"
                                    />
                                )}
                                {entry.hasAfter && (
                                    <Side
                                        title="After"
                                        rows={entry.rows}
                                        side="after"
                                    />
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

AuditLogEntry.layout = {
    breadcrumbs: [
        {
            title: 'Audit log',
            href: index(),
        },
    ],
};
