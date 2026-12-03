import { useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { store as storeOccupant } from '@/routes/tenant/occupants';

export type SimpleVacantUnit = {
    id: number;
    name: string;
    type: string | null;
    rent_amount: string | null;
    rent_frequency: string | null;
};

export type SimplePropertyOption = {
    id: number;
    name: string;
    slug: string;
    units: SimpleVacantUnit[];
};

type Props = {
    open: boolean;
    onClose: () => void;
    properties: SimplePropertyOption[];
    currency: string;
};

export function SimpleAddTenantSheet({
    open,
    onClose,
    properties,
    currency,
}: Props) {
    const t = useT();
    const firstProperty =
        properties.find((item) => item.units.length > 0) ??
        properties[0] ??
        null;
    const hasAnyUnit = properties.some((item) => item.units.length > 0);
    const [propertyId, setPropertyId] = useState(
        firstProperty ? String(firstProperty.id) : '',
    );
    const [unitId, setUnitId] = useState('');
    const [rent, setRent] = useState('');

    const property = properties.find((item) => String(item.id) === propertyId);
    const units = property?.units ?? [];

    const form = useForm({
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        status: 'active',
        move_in_now: 1,
        record_move_in_payments: 0,
        unit_ids: [] as number[],
        lease: {
            rent_amount: '',
            rent_frequency: 'monthly',
            currency,
        },
    });

    function chooseUnit(value: string) {
        setUnitId(value);

        const unit = units.find((item) => String(item.id) === value);
        const amount = unit?.rent_amount ? String(unit.rent_amount) : '';

        setRent(amount);
        form.setData('lease.rent_amount', amount);
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!property || unitId === '') {
            return;
        }

        form.transform((data) => ({
            ...data,
            unit_ids: [Number(unitId)],
        }));

        form.post(storeOccupant(property.slug).url, {
            preserveScroll: true,
        });
    }

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('sheet.add_tenant')}
            description={t('sheet.add_tenant_hint')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('sheet.adding')
                                : t('sheet.add_tenant'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-add-tenant-form',
                            disabled:
                                form.processing || unitId === '' || rent === '',
                        },
                    ]}
                />
            }
        >
            {!hasAnyUnit ? (
                <div className="flex flex-col items-center gap-3 py-10 text-center">
                    <Building2 className="size-8 text-muted-foreground" />
                    <div>
                        <p className="font-medium">No vacant units</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Add units to a house before moving a tenant in.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <a href="/properties">Open houses</a>
                    </Button>
                </div>
            ) : (
                <form
                    id="simple-add-tenant-form"
                    onSubmit={submit}
                    className="space-y-4 pb-4"
                >
                    {properties.length > 1 && (
                        <div className="grid gap-2">
                            <Label>House</Label>
                            <Select
                                value={propertyId}
                                onValueChange={(value) => {
                                    setPropertyId(value);
                                    setUnitId('');
                                    setRent('');
                                    form.setData('lease.rent_amount', '');
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Choose a house" />
                                </SelectTrigger>
                                <SelectContent>
                                    {properties.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={String(item.id)}
                                        >
                                            {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label>Unit</Label>
                        <Select value={unitId} onValueChange={chooseUnit}>
                            <SelectTrigger>
                                <SelectValue placeholder="Choose a vacant unit" />
                            </SelectTrigger>
                            <SelectContent>
                                {units.map((unit) => (
                                    <SelectItem
                                        key={unit.id}
                                        value={String(unit.id)}
                                    >
                                        {unit.name}
                                        {unit.type ? ` · ${unit.type}` : ''}
                                        {unit.rent_amount
                                            ? ` · ${formatMoney(unit.rent_amount, currency)}`
                                            : ''}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.unit_ids} />
                    </div>

                    <div className="grid gap-2 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="simple-tenant-first">
                                First name
                            </Label>
                            <Input
                                id="simple-tenant-first"
                                required
                                value={form.data.first_name}
                                onChange={(event) =>
                                    form.setData(
                                        'first_name',
                                        event.target.value,
                                    )
                                }
                                autoFocus
                            />
                            <InputError message={form.errors.first_name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="simple-tenant-last">
                                Last name (optional)
                            </Label>
                            <Input
                                id="simple-tenant-last"
                                value={form.data.last_name}
                                onChange={(event) =>
                                    form.setData(
                                        'last_name',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.last_name} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="simple-tenant-phone">Phone</Label>
                        <Input
                            id="simple-tenant-phone"
                            type="tel"
                            required
                            value={form.data.phone}
                            onChange={(event) =>
                                form.setData('phone', event.target.value)
                            }
                            placeholder="0712 000 000"
                        />
                        <InputError
                            message={form.errors.phone ?? form.errors.email}
                        />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="simple-tenant-rent">
                            Monthly rent ({currency})
                        </Label>
                        <Input
                            id="simple-tenant-rent"
                            type="number"
                            min="0"
                            step="0.01"
                            inputMode="decimal"
                            value={rent}
                            onChange={(event) => {
                                setRent(event.target.value);
                                form.setData(
                                    'lease.rent_amount',
                                    event.target.value,
                                );
                            }}
                        />
                        <InputError
                            message={form.errors['lease.rent_amount']}
                        />
                    </div>

                    <p className="text-xs text-muted-foreground">
                        Adding a tenant starts the tenancy. No payment is
                        recorded; use Record payment when they pay.
                    </p>
                </form>
            )}
        </ResponsiveOverlay>
    );
}
