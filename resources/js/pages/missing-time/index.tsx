import { Head, Link, router } from '@inertiajs/react';
import PeopleTabs from '@/components/people-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as missingTime, reminder } from '@/routes/missing-time';
import { show as showPerson } from '@/routes/people';
import { index as timesheet } from '@/routes/timesheet';

type Person = {
    id: number;
    name: string;
    dates: string[];
    lastLogged: string | null;
    remindedToday: boolean;
};

type Props = {
    canOpenTimesheet: boolean;
    people: Person[];
};

const dayLabel = (date: string): string =>
    new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    });

const longDate = (date: string): string =>
    new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

export default function MissingTime({ canOpenTimesheet, people }: Props) {
    const sendReminder = (person: Person) =>
        router.post(reminder.url(person.id), {}, { preserveScroll: true });

    return (
        <>
            <Head title="Missing time" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4">
                <PeopleTabs />

                <div>
                    <h1 className="text-2xl font-bold tracking-tight">
                        Missing time
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        People with 3 or more weekdays without time in the last
                        two weeks (months already approved are not counted).
                        Open their timesheet to add the time, or send a
                        reminder; a reminder email is written at most once a day
                        per person.
                    </p>
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm" data-test="missing-time">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Person
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Missing days
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Last time logged
                                </th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {people.map((person) => (
                                <tr
                                    key={person.id}
                                    className="border-t align-top"
                                    data-test="missing-row"
                                >
                                    <td className="px-4 py-3 font-medium">
                                        <Link
                                            href={
                                                canOpenTimesheet
                                                    ? timesheet({
                                                          query: {
                                                              user: person.id,
                                                              date: person
                                                                  .dates[0],
                                                          },
                                                      })
                                                    : showPerson(person.id)
                                            }
                                            className="hover:underline"
                                        >
                                            {person.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="mb-1 font-medium">
                                            {person.dates.length} days
                                        </div>
                                        <div className="flex flex-wrap gap-1">
                                            {person.dates.map((date) => (
                                                <Badge
                                                    key={date}
                                                    variant="outline"
                                                >
                                                    {dayLabel(date)}
                                                </Badge>
                                            ))}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                        {person.lastLogged
                                            ? longDate(person.lastLogged)
                                            : 'Never'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex flex-wrap justify-end gap-2">
                                            {canOpenTimesheet && (
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={timesheet({
                                                            query: {
                                                                user: person.id,
                                                                date: person
                                                                    .dates[0],
                                                            },
                                                        })}
                                                    >
                                                        Open timesheet
                                                    </Link>
                                                </Button>
                                            )}
                                            <Button
                                                size="sm"
                                                disabled={person.remindedToday}
                                                onClick={() =>
                                                    sendReminder(person)
                                                }
                                                data-test="send-reminder"
                                            >
                                                {person.remindedToday
                                                    ? 'Reminder sent today'
                                                    : 'Send reminder'}
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {people.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        Nobody has missing time.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

MissingTime.layout = {
    breadcrumbs: [{ title: 'Missing time', href: missingTime() }],
};
