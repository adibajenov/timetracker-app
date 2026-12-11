import { Link, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';

export type Pagination = {
    from: number;
    to: number;
    total: number;
    perPage: number;
    perPageOptions: number[];
    previousUrl: string | null;
    nextUrl: string | null;
};

/** Summary, "per page" choice and Previous/Next for a paginated list page. */
export default function Pager({ pagination }: { pagination: Pagination }) {
    const { url } = usePage();

    const changePerPage = (perPage: string) => {
        const target = new URL(url, window.location.origin);
        const query = Object.fromEntries(target.searchParams);
        delete query.page;

        router.get(
            target.pathname,
            { ...query, perPage },
            { preserveScroll: true },
        );
    };

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
            <span data-test="pager-summary">
                {pagination.total === 0
                    ? 'Showing 0 of 0'
                    : `Showing ${pagination.from}–${pagination.to} of ${pagination.total}`}
            </span>
            <span className="flex items-center gap-3">
                <label className="flex items-center gap-2">
                    Per page
                    <NativeSelect
                        value={pagination.perPage}
                        onChange={(event) => changePerPage(event.target.value)}
                        className="h-8 w-20"
                        data-test="per-page"
                    >
                        {pagination.perPageOptions.map((option) => (
                            <option key={option} value={option}>
                                {option}
                            </option>
                        ))}
                    </NativeSelect>
                </label>
                {pagination.previousUrl ? (
                    <Button size="sm" variant="secondary" asChild>
                        <Link href={pagination.previousUrl} preserveScroll>
                            Previous
                        </Link>
                    </Button>
                ) : (
                    <Button size="sm" variant="secondary" disabled>
                        Previous
                    </Button>
                )}
                {pagination.nextUrl ? (
                    <Button size="sm" variant="secondary" asChild>
                        <Link href={pagination.nextUrl} preserveScroll>
                            Next
                        </Link>
                    </Button>
                ) : (
                    <Button size="sm" variant="secondary" disabled>
                        Next
                    </Button>
                )}
            </span>
        </div>
    );
}
