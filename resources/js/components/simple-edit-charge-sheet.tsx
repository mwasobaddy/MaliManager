import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';
import { update as updateCharge } from '@/routes/tenant/charges';

export type SimpleChargeRow = {
    id: number;
    name: string;
    kind: string;
    amount: string;
    currency: string;
    is_active: boolean;
    tenant_name: string | null;
    unit_name: string | null;
    meta: {
        previous_reading?: string;
        current_reading?: string;
        rate?: string;
    } | null;
};

type Props = {
    charge: SimpleChargeRow;
    open: boolean;
    onClose: () => void;
};

export function SimpleEditChargeSheet({ charge, open, onClose }: Props) {
    const t = useT();
    const form = useForm({
        name: charge.name,
        amount: charge.amount,
        kind: charge.kind,
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        form.put(updateCharge(charge.id).url, { preserveScroll: true });
    }

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('sheet.edit_charge')}
            description={`${charge.unit_name ?? t('sheet.unit')} · ${charge.tenant_name ?? t('sheet.tenant')}`}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('common.saving')
                                : t('sheet.save_charge'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-edit-charge-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="simple-edit-charge-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="simple-charge-name">Name</Label>
                    <Input
                        id="simple-charge-name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        autoFocus
                    />
                    <InputError message={form.errors.name} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="simple-charge-edit-amount">
                        Amount ({charge.currency})
                    </Label>
                    <Input
                        id="simple-charge-edit-amount"
                        type="number"
                        min="0.01"
                        step="0.01"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(event) =>
                            form.setData('amount', event.target.value)
                        }
                    />
                    <InputError message={form.errors.amount} />
                </div>

                <div className="grid gap-2">
                    <Label>Repeat</Label>
                    <div className="grid grid-cols-2 gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={
                                form.data.kind === 'fixed'
                                    ? 'default'
                                    : 'outline'
                            }
                            onClick={() => form.setData('kind', 'fixed')}
                        >
                            Every month
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={
                                form.data.kind === 'one_time'
                                    ? 'default'
                                    : 'outline'
                            }
                            onClick={() => form.setData('kind', 'one_time')}
                        >
                            One time
                        </Button>
                    </div>
                </div>

                {charge.meta?.previous_reading && (
                    <p className="rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground">
                        Meter reading {charge.meta.previous_reading} →{' '}
                        {charge.meta.current_reading} × {charge.meta.rate} per
                        unit.
                    </p>
                )}
            </form>
        </ResponsiveOverlay>
    );
}
