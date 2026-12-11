import { Head, Link, router } from '@inertiajs/react';
import EmailStatus from '@/components/email-status';
import Pager, { type Pagination } from '@/components/pager';
import SettingsTabs from '@/components/settings-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/outgoing-emails';

type Email = {
    id: number;
    created: string;
    to: string;
    subject: string;
    status: string;
    errors: number;
};

type Props = {
    filters: { to: string; subject: string; from: string; until: string };
    emails: Email[];
    pagination: Pagination;
};

export default function OutgoingEmails({ filters, emails, pagination }: Props) {
    const apply = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        router.get(
            index.url(),
            Object.fromEntries(new FormData(event.currentTarget)),
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Emails" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <SettingsTabs />

                <div>
                    <h1 className="text-2xl font-bold tracking-tight">
                        Emails
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Every email the application has written to be sent,
                        newest first (the last two months unless you change the
                        dates). Open one to preview it.
                    </p>
                </div>

                <form
                    key={JSON.stringify(filters)}
                    onSubmit={apply}
                    className="flex flex-wrap items-end gap-3"
                    data-test="email-filters"
                >
                    <input
                        type="hidden"
                        name="perPage"
                        value={pagination.perPage}
                    />
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        To
                        <Input
                            name="to"
                            defaultValue={filters.to}
                            placeholder="Part of an address"
                            className="w-56"
                        />
                    </label>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Subject
                        <Input
                            name="subject"
                            defaultValue={filters.subject}
                            placeholder="Part of the subject"
                            className="w-64"
                        />
                    </label>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        From
                        <Input
                            type="date"
                            name="from"
                            defaultValue={filters.from}
                            className="w-40"
                        />
                    </label>
                    <label className="grid gap-1 text-sm text-muted-foreground">
                        Until
                        <Input
                            type="date"
                            name="until"
                            defaultValue={filters.until}
                            className="w-40"
                        />
                    </label>
                    <Button type="submit">Filter</Button>
                    <Button asChild variant="outline">
                        <Link href={index()}>Reset</Link>
                    </Button>
                </form>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Created
                                </th>
                                <th className="px-4 py-2 font-medium">To</th>
                                <th className="px-4 py-2 font-medium">
                                    Subject
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {emails.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        No emails match these filters.
                                    </td>
                                </tr>
                            )}
                            {emails.map((email) => (
                                <tr key={email.id} className="border-t">
                                    <td className="px-4 py-2 whitespace-nowrap">
                                        {email.created}
                                    </td>
                                    <td className="px-4 py-2">{email.to}</td>
                                    <td className="px-4 py-2">
                                        {email.subject}
                                    </td>
                                    <td className="px-4 py-2 whitespace-nowrap">
                                        <EmailStatus status={email.status} />
                                        {email.errors > 0 && (
                                            <span className="ml-2 text-xs text-muted-foreground">
                                                {email.errors} failed
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        <Link
                                            href={show(email.id)}
                                            className="underline underline-offset-4"
                                        >
                                            Preview
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <Pager pagination={pagination} />
            </div>
        </>
    );
}

OutgoingEmails.layout = {
    breadcrumbs: [
        {
            title: 'Emails',
            href: index(),
        },
    ],
};
