import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

type Option = { value: string; label: string };

type Props = {
    /** Submitted as `name[]`, one hidden field per chosen value. */
    name: string;
    options: Option[];
    selected: string[];
    /** Shown when nothing is chosen, for example "All projects". */
    placeholder: string;
    /** Used in the summary when several are chosen: "2 projects". */
    noun: string;
    className?: string;
};

/**
 * A button that expands into a list of checkboxes, for filters that take several values.
 * Nothing chosen means "all".
 */
export default function MultiSelect({
    name,
    options,
    selected: initial,
    placeholder,
    noun,
    className = 'w-48',
}: Props) {
    const [selected, setSelected] = useState<string[]>(initial);

    const toggle = (value: string, checked: boolean) =>
        setSelected((current) =>
            checked
                ? [...current, value]
                : current.filter((item) => item !== value),
        );

    const summary =
        selected.length === 0
            ? placeholder
            : selected.length === 1
              ? (options.find((option) => option.value === selected[0])
                    ?.label ?? placeholder)
              : `${selected.length} ${noun}`;

    return (
        <>
            {selected.map((value) => (
                <input
                    key={value}
                    type="hidden"
                    name={`${name}[]`}
                    value={value}
                />
            ))}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        className={`${className} justify-between font-normal`}
                        data-test={`multi-${name}`}
                    >
                        <span className="truncate">{summary}</span>
                        <ChevronDown />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="start"
                    className="max-h-72 min-w-48 overflow-y-auto"
                >
                    {options.map((option) => (
                        <DropdownMenuCheckboxItem
                            key={option.value}
                            checked={selected.includes(option.value)}
                            onCheckedChange={(checked) =>
                                toggle(option.value, checked === true)
                            }
                            onSelect={(event) => event.preventDefault()}
                        >
                            {option.label}
                        </DropdownMenuCheckboxItem>
                    ))}
                    {selected.length > 0 && (
                        <>
                            <DropdownMenuSeparator />
                            <button
                                type="button"
                                onClick={() => setSelected([])}
                                className="w-full rounded-sm px-2 py-1.5 text-left text-sm text-muted-foreground hover:bg-accent"
                            >
                                Clear selection
                            </button>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </>
    );
}
