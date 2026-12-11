import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';

type Props = {
    billabilities: { value: string; label: string }[];
    errors: Partial<
        Record<'name' | 'default_billability' | 'is_active', string>
    >;
    defaults?: { name: string; billability: string; isActive: boolean };
};

export default function ActivityFields({
    billabilities,
    errors,
    defaults = { name: '', billability: 'configurable', isActive: true },
}: Props) {
    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="name">Name</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    maxLength={100}
                    defaultValue={defaults.name}
                    autoFocus
                />
                <InputError message={errors.name} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="default_billability">Default billability</Label>
                <NativeSelect
                    id="default_billability"
                    name="default_billability"
                    defaultValue={defaults.billability}
                >
                    {billabilities.map((billability) => (
                        <option
                            key={billability.value}
                            value={billability.value}
                        >
                            {billability.label}
                        </option>
                    ))}
                </NativeSelect>
                <p className="text-sm text-muted-foreground">
                    Configurable lets each project choose. A change applies to
                    new entries only; existing entries keep the value they were
                    saved with.
                </p>
                <InputError message={errors.default_billability} />
            </div>

            <div className="grid gap-2">
                <label className="flex items-center gap-2 text-sm font-medium">
                    <input type="hidden" name="is_active" value="0" />
                    <input
                        type="checkbox"
                        name="is_active"
                        value="1"
                        defaultChecked={defaults.isActive}
                        className="size-4"
                    />
                    Active
                </label>
                <p className="text-sm text-muted-foreground">
                    An inactive activity is hidden from the entry form and from
                    the activities a project can enable, and accepts no new
                    time. Existing time stays in history and reports.
                </p>
                <InputError message={errors.is_active} />
            </div>
        </>
    );
}
