import { cn } from '@/lib/utils';

const styles: Record<string, string> = {
    sent: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300',
    pending: 'bg-muted text-muted-foreground',
    retrying:
        'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300',
    failed: 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-300',
};

const labels: Record<string, string> = {
    sent: 'Sent',
    pending: 'Pending',
    retrying: 'Retrying',
    failed: 'Failed',
};

export default function EmailStatus({ status }: { status: string }) {
    return (
        <span
            className={cn(
                'inline-block rounded-full px-2 py-0.5 text-xs font-medium',
                styles[status],
            )}
            data-test={`status-${status}`}
        >
            {labels[status] ?? status}
        </span>
    );
}
