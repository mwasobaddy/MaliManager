import { useForm } from '@inertiajs/react';
import { AlertTriangle, Check } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { moveOut as moveOutOccupant } from '@/routes/tenant/occupants';

export type SimpleMoveOutLease = {
    lease_id: number;
    unit_name: string | null;
    rent: string;
    deposit: string;
    outstanding: string;
    refund_filed: boolean;
    currency: string;
};

export type SimpleMoveOutContext = {
    occupant_id: number;
    name: string;
    property_name: string | null;
    property_slug: string | null;
    unit_names: string[];
    deposit: string;
    outstanding: string;
    leases: SimpleMoveOutLease[];
    currency: string;
};

type Props = {
    open: boolean;
    onClose: () => void;
    context: SimpleMoveOutContext;
};

const STEPS = [
    'sheet.move_out_step_tenancy',
    'sheet.move_out_step_deposit',
    'sheet.move_out_step_confirm',
];

export function SimpleMoveOutSheet({ open, onClose, context }: Props) {
    const t = useT();
    const [step, setStep] = useState(1);
    const form = useForm({ password: '' });

    function submit(event: FormEvent) {
        event.preventDefault();

        if (context.property_slug === null) {
            return;
        }

        form.post(
            moveOutOccupant({
                property: context.property_slug,
                occupant: context.occupant_id,
            }).url,
            { preserveScroll: true },
        );
    }

    function close() {
        setStep(1);
        onClose();
    }

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    close();
                }
            }}
            title={t('sheet.move_out_title', { name: context.name })}
            description={t('sheet.move_out_hint')}
            footer={
                <OverlayFooter
                    onCancel={step === 1 ? close : () => setStep(step - 1)}
                    cancelLabel={step === 1 ? 'Cancel' : 'Back'}
                    actions={
                        step < 3
                            ? [
                                  {
                                      label: t('common.continue'),
                                      tone: 'primary',
                                      onClick: () => setStep(step + 1),
                                  },
                              ]
                            : [
                                  {
                                      label: form.processing
                                          ? t('sheet.moving_out')
                                          : t('sheet.move_out'),
                                      tone: 'danger',
                                      type: 'submit',
                                      form: 'simple-move-out-form',
                                      disabled: form.processing,
                                  },
                              ]
                    }
                />
            }
        >
            <div className="space-y-5 pb-4">
                <ol className="flex items-center gap-2 text-xs">
                    {STEPS.map((label, index) => {
                        const number = index + 1;
                        const done = number < step;
                        const active = number === step;

                        return (
                            <li
                                key={t(label)}
                                className="flex flex-1 items-center gap-2"
                            >
                                <span
                                    className={cn(
                                        'grid size-5 shrink-0 place-items-center rounded-full border text-[10px] font-semibold',
                                        done &&
                                            'border-brand-primary-600 bg-brand-primary-600 text-white',
                                        active &&
                                            'border-brand-primary-600 text-primary-text',
                                        !done &&
                                            !active &&
                                            'border-border text-muted-foreground',
                                    )}
                                >
                                    {done ? (
                                        <Check className="size-3" />
                                    ) : (
                                        number
                                    )}
                                </span>
                                <span
                                    className={cn(
                                        'truncate',
                                        active
                                            ? 'font-medium text-foreground'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {t(label)}
                                </span>
                            </li>
                        );
                    })}
                </ol>

                {step === 1 && (
                    <div className="space-y-3">
                        <dl className="divide-y divide-border rounded-xl border border-border text-sm">
                            <div className="flex justify-between gap-4 px-4 py-3">
                                <dt className="text-muted-foreground">House</dt>
                                <dd className="text-right font-medium">
                                    {context.property_name ?? '—'}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-4 px-4 py-3">
                                <dt className="text-muted-foreground">Unit</dt>
                                <dd className="text-right font-medium">
                                    {context.unit_names.join(', ') || '—'}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-4 px-4 py-3">
                                <dt className="text-muted-foreground">
                                    Outstanding
                                </dt>
                                <dd className="text-right font-medium tabular-nums">
                                    {formatMoney(
                                        context.outstanding,
                                        context.currency,
                                    )}
                                </dd>
                            </div>
                        </dl>

                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border text-sm">
                            {context.leases.map((lease) => (
                                <div
                                    key={lease.lease_id}
                                    className="flex items-center justify-between gap-3 px-4 py-2.5"
                                >
                                    <span className="min-w-0 truncate">
                                        {lease.unit_name ?? 'Unit'}
                                    </span>
                                    <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                        {formatMoney(
                                            lease.rent,
                                            lease.currency,
                                        )}
                                        /mo
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {step === 2 && (
                    <div className="space-y-3">
                        <div className="rounded-xl border border-border bg-muted/40 p-4 text-sm">
                            <p className="font-medium">
                                Deposit held:{' '}
                                {formatMoney(context.deposit, context.currency)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                A refund is filed for inspection when the
                                tenancy ends. Deductions for damage are decided
                                after inspection; the outstanding balance stays
                                on the tenant's record.
                            </p>
                        </div>

                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border text-sm">
                            {context.leases.map((lease) => (
                                <div key={lease.lease_id} className="px-4 py-3">
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="truncate font-medium">
                                            {lease.unit_name ?? 'Unit'}
                                        </span>
                                        <span className="shrink-0 tabular-nums">
                                            {formatMoney(
                                                lease.deposit,
                                                lease.currency,
                                            )}
                                        </span>
                                    </div>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {Number(lease.deposit) > 0
                                            ? lease.refund_filed
                                                ? 'Refund already filed'
                                                : 'Refund will be filed after inspection'
                                            : 'No deposit held'}
                                        {Number(lease.outstanding) > 0
                                            ? ` · ${formatMoney(lease.outstanding, lease.currency)} still owed`
                                            : ''}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {step === 3 && (
                    <form
                        id="simple-move-out-form"
                        onSubmit={submit}
                        className="space-y-4"
                    >
                        <div className="rounded-xl border border-status-warning-bg bg-status-warning-bg p-3 text-sm text-status-warning-fg">
                            <div className="flex gap-2">
                                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                <p>
                                    The active lease ends, the unit becomes
                                    vacant, and any deposit refund is filed
                                    automatically. This cannot be undone from
                                    Simple.
                                </p>
                            </div>
                        </div>

                        <dl className="divide-y divide-border rounded-xl border border-border text-sm">
                            <div className="flex justify-between gap-4 px-4 py-3">
                                <dt className="text-muted-foreground">
                                    {context.name}
                                </dt>
                                <dd className="text-right font-medium">
                                    {context.unit_names.join(', ')}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-4 px-4 py-3">
                                <dt className="text-muted-foreground">
                                    Deposit
                                </dt>
                                <dd className="text-right font-medium tabular-nums">
                                    {formatMoney(
                                        context.deposit,
                                        context.currency,
                                    )}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-4 px-4 py-3">
                                <dt className="text-muted-foreground">
                                    Outstanding
                                </dt>
                                <dd className="text-right font-medium tabular-nums">
                                    {formatMoney(
                                        context.outstanding,
                                        context.currency,
                                    )}
                                </dd>
                            </div>
                        </dl>

                        <div className="grid gap-2">
                            <Label htmlFor="simple-move-out-password">
                                Confirm your password
                            </Label>
                            <Input
                                id="simple-move-out-password"
                                type="password"
                                value={form.data.password}
                                onChange={(event) =>
                                    form.setData('password', event.target.value)
                                }
                                autoComplete="current-password"
                                autoFocus
                            />
                            <InputError message={form.errors.password} />
                        </div>
                    </form>
                )}
            </div>
        </ResponsiveOverlay>
    );
}
