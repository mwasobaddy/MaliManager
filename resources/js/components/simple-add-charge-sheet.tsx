import { useForm } from '@inertiajs/react';
import { CheckCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { store as storeCharge } from '@/routes/tenant/charges';

export type SimpleChargeUnit = {
    unit_id: number;
    lease_id: number;
    unit_name: string | null;
    property_name: string | null;
    tenant_name: string;
    rent: string;
    currency: string;
};

type Props = {
    open: boolean;
    onClose: () => void;
    units: SimpleChargeUnit[];
    currency: string;
};

const PRESETS = ['Water', 'Garbage', 'Security', 'Service charge'];

export function SimpleAddChargeSheet({
    open,
    onClose,
    units,
    currency,
}: Props) {
    const t = useT();
    const [selected, setSelected] = useState<number[]>([]);
    const [preset, setPreset] = useState('Water');

    const form = useForm({
        unit_ids: [] as number[],
        name: 'Water',
        kind: 'fixed',
        amount: '',
        previous_reading: '',
        current_reading: '',
        rate: '',
        currency,
    });

    const metered = form.data.kind === 'metered';

    function toggle(unitId: number) {
        setSelected((current) => {
            const next = metered
                ? [unitId]
                : current.includes(unitId)
                  ? current.filter((id) => id !== unitId)
                  : [...current, unitId];

            form.setData('unit_ids', next);

            return next;
        });
    }

    function toggleAll() {
        const next =
            selected.length === units.length ? [] : units.map((u) => u.unit_id);
        setSelected(next);
        form.setData('unit_ids', next);
    }

    function chooseKind(kind: string) {
        form.setData('kind', kind);

        if (kind === 'metered' && selected.length > 1) {
            const first = [selected[0]];
            setSelected(first);
            form.setData('unit_ids', first);
        }
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        form.post(storeCharge().url, {
            preserveScroll: true,
        });
    }

    const consumption =
        Number(form.data.current_reading || 0) -
        Number(form.data.previous_reading || 0);
    const meteredTotal = Math.max(0, consumption * Number(form.data.rate || 0));
    const total = metered
        ? meteredTotal
        : Number(form.data.amount || 0) * selected.length;
    const allSelected = units.length > 0 && selected.length === units.length;
    const amountValid = metered
        ? meteredTotal > 0
        : Number(form.data.amount) > 0;

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('sheet.add_charge')}
            description={t('sheet.add_charge_hint')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('sheet.adding')
                                : t('charges.add_charge'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-add-charge-form',
                            disabled:
                                form.processing ||
                                selected.length === 0 ||
                                !amountValid ||
                                (metered && selected.length !== 1),
                        },
                    ]}
                />
            }
        >
            {units.length === 0 ? (
                <p className="py-8 text-center text-sm text-muted-foreground">
                    No active tenants yet. Add a tenant first.
                </p>
            ) : (
                <form
                    id="simple-add-charge-form"
                    onSubmit={submit}
                    className="space-y-4 pb-4"
                >
                    <div className="grid gap-2">
                        <Label>Charge</Label>
                        <div className="flex flex-wrap gap-2">
                            {PRESETS.map((item) => (
                                <Button
                                    key={item}
                                    type="button"
                                    size="sm"
                                    variant={
                                        form.data.name === item
                                            ? 'default'
                                            : 'outline'
                                    }
                                    onClick={() => {
                                        setPreset(item);
                                        form.setData('name', item);
                                    }}
                                >
                                    {item}
                                </Button>
                            ))}
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    preset === 'Other' ? 'default' : 'outline'
                                }
                                onClick={() => {
                                    setPreset('Other');
                                    form.setData('name', '');
                                }}
                            >
                                Other
                            </Button>
                        </div>
                        {preset === 'Other' && (
                            <Input
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                placeholder="Charge name"
                            />
                        )}
                        <InputError message={form.errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label>Repeat</Label>
                        <div className="grid grid-cols-3 gap-2">
                            <Button
                                type="button"
                                variant={
                                    form.data.kind === 'fixed'
                                        ? 'default'
                                        : 'outline'
                                }
                                size="sm"
                                onClick={() => chooseKind('fixed')}
                            >
                                Every month
                            </Button>
                            <Button
                                type="button"
                                variant={
                                    form.data.kind === 'one_time'
                                        ? 'default'
                                        : 'outline'
                                }
                                size="sm"
                                onClick={() => chooseKind('one_time')}
                            >
                                One time
                            </Button>
                            <Button
                                type="button"
                                variant={metered ? 'default' : 'outline'}
                                size="sm"
                                onClick={() => chooseKind('metered')}
                            >
                                Metered
                            </Button>
                        </div>
                    </div>

                    {metered ? (
                        <div className="grid gap-3 rounded-lg border border-border p-3">
                            <p className="text-xs text-muted-foreground">
                                One unit at a time. Enter the meter readings and
                                the rate per unit.
                            </p>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="grid gap-1">
                                    <Label className="text-xs">Previous</Label>
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        inputMode="decimal"
                                        value={form.data.previous_reading}
                                        onChange={(event) =>
                                            form.setData(
                                                'previous_reading',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label className="text-xs">Current</Label>
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        inputMode="decimal"
                                        value={form.data.current_reading}
                                        onChange={(event) =>
                                            form.setData(
                                                'current_reading',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label className="text-xs">
                                        Rate per unit ({currency})
                                    </Label>
                                    <Input
                                        type="number"
                                        min="0.01"
                                        step="0.01"
                                        inputMode="decimal"
                                        value={form.data.rate}
                                        onChange={(event) =>
                                            form.setData(
                                                'rate',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label className="text-xs">
                                        Billable amount
                                    </Label>
                                    <p className="flex h-10 items-center text-lg font-semibold tabular-nums">
                                        {formatMoney(meteredTotal, currency)}
                                    </p>
                                </div>
                            </div>
                            <InputError
                                message={
                                    form.errors.current_reading ??
                                    form.errors.rate
                                }
                            />
                        </div>
                    ) : (
                        <div className="grid gap-2">
                            <Label htmlFor="simple-charge-amount">
                                Amount per unit ({currency})
                            </Label>
                            <Input
                                id="simple-charge-amount"
                                type="number"
                                min="0.01"
                                step="0.01"
                                inputMode="decimal"
                                value={form.data.amount}
                                onChange={(event) =>
                                    form.setData('amount', event.target.value)
                                }
                                autoFocus
                            />
                            <InputError message={form.errors.amount} />
                        </div>
                    )}

                    <div className="grid gap-2">
                        <div className="flex items-center justify-between">
                            <Label>Units</Label>
                            {!metered && (
                                <button
                                    type="button"
                                    onClick={toggleAll}
                                    className="inline-flex items-center gap-1 text-xs font-medium text-primary-text"
                                >
                                    <CheckCheck className="size-3.5" />
                                    {allSelected ? 'Clear all' : 'Select all'}
                                </button>
                            )}
                        </div>
                        <div className="max-h-52 divide-y divide-border overflow-y-auto rounded-lg border border-border">
                            {units.map((unit) => {
                                const checked = selected.includes(unit.unit_id);

                                return (
                                    <label
                                        key={unit.unit_id}
                                        className={cn(
                                            'flex cursor-pointer items-center gap-3 px-3 py-2.5 text-sm transition-colors',
                                            checked && 'bg-brand-primary-100',
                                        )}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            onChange={() =>
                                                toggle(unit.unit_id)
                                            }
                                            className="size-4 accent-primary"
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">
                                                {unit.unit_name}
                                            </span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {unit.tenant_name}
                                                {unit.property_name
                                                    ? ` · ${unit.property_name}`
                                                    : ''}
                                            </span>
                                        </span>
                                        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                            {formatMoney(
                                                unit.rent,
                                                unit.currency,
                                            )}
                                        </span>
                                    </label>
                                );
                            })}
                        </div>
                        <InputError message={form.errors.unit_ids} />
                    </div>

                    {selected.length > 0 && amountValid && (
                        <p className="rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground">
                            {formatMoney(total, currency)} across{' '}
                            {selected.length} unit
                            {selected.length === 1 ? '' : 's'}.
                        </p>
                    )}
                </form>
            )}
        </ResponsiveOverlay>
    );
}
