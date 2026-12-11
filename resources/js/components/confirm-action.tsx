import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

type Props = {
    label: string;
    title: string;
    description: string;
    form: { action: string; method: 'get' | 'post' };
    variant?: 'destructive' | 'outline' | 'secondary' | 'link' | 'ghost';
    size?: 'default' | 'sm' | 'icon';
    icon?: ReactNode;
    disabled?: boolean;
    testId?: string;
};

/**
 * A button that asks for confirmation before it submits its form (a delete, usually).
 */
export default function ConfirmAction({
    label,
    title,
    description,
    form,
    variant = 'destructive',
    size = 'default',
    icon,
    disabled = false,
    testId,
}: Props) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant={variant}
                    size={size}
                    disabled={disabled}
                    data-test={testId}
                    aria-label={icon ? label : undefined}
                    title={icon ? label : undefined}
                >
                    {icon ?? label}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <Form {...form}>
                    {({ processing }) => (
                        <>
                            <DialogHeader>
                                <DialogTitle>{title}</DialogTitle>
                                <DialogDescription>
                                    {description}
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter className="mt-4">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                    data-test={
                                        testId ? `confirm-${testId}` : undefined
                                    }
                                >
                                    {label}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
