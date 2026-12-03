import { router, useForm, usePage } from '@inertiajs/react';
import { Banknote, CalendarDays } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { enqueueOfflinePayment, newClientUuid } from '@/lib/offline-payments';
import type { OfflinePaymentPayload } from '@/lib/offline-payments';
import { cn } from '@/lib/utils';
import { overview as overviewIndex } from '@/routes/tenant';
import { store as storePaymentRoute } from '@/routes/tenant/payments';

export type SimplePaymentContext = {
    lease_id: number;
    tenant_name: string;
    unit_name: string | null;
    property_name: string | null;
    amount: string;
    outstanding: string;
    currency: string;
    period_label: string;
    period_start: string;
    period_end: string;
};

type Props = {
    context: SimplePaymentContext;
    open: boolean;
    onClose: () => void;
};

const METHODS = [
    { value: 'cash', label: 'method.cash' },
    { value: 'mpesa', label: 'method.mpesa' },
    { value: 'bank', label: 'method.bank' },
    { value: 'other', label: 'method.other' },
];

export function SimplePaymentSheet({ context, open, onClose }: Props) {
    const t = useT();
    const { auth } = usePage<{ auth: { user: { id: number } } }>().props;
    const [submitting, setSubmitting] = useState(false);
    const [clientUuid] = useState(() => newClientUuid());
    const form = useForm({
        lease_id: String(context.lease_id),
        amount: context.amount,
        currency: context.currency,
        paid_on: new Date().toISOString().slice(0, 10),
        period_start: context.period_start,
        period_end: context.period_end,
        method: 'cash',
        reference: '',
        status: 'received',
        notes: '',
    });

    function csrfToken(): string {
        return (
            document
                .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.getAttribute('content') ?? ''
        );
    }

    async function submit(event: FormEvent) {
        event.preventDefault();

        if (submitting) {
            return;
        }

        setSubmitting(true);

        const payload: OfflinePaymentPayload = {
            client_uuid: clientUuid,
            lease_id: form.data.lease_id,
            amount: form.data.amount,
            currency: form.data.currency,
            paid_on: form.data.paid_on,
            period_start: form.data.period_start,
            period_end: form.data.period_end,
            method: form.data.method,
            reference: form.data.reference,
            status: form.data.status,
            notes: form.data.notes,
            recorded_offline_at: null,
        };
        const display = {
            tenant_name: context.tenant_name,
            unit_name: context.unit_name,
            property_name: context.property_name,
            created_by: auth.user.id,
        };

        if (!navigator.onLine) {
            enqueueOfflinePayment(payload, display);
            toast.success(t('offline.saved'));
            onClose();
            setSubmitting(false);

            return;
        }

        try {
            const response = await fetch(storePaymentRoute().url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });

            if (response.status === 422) {
                const data = (await response.json()) as {
                    errors?: Record<string, string | string[]>;
                };

                Object.entries(data.errors ?? {}).forEach(([key, value]) => {
                    form.setError(
                        key as keyof typeof form.data,
                        Array.isArray(value) ? value[0] : value,
                    );
                });
                setSubmitting(false);

                return;
            }

            if (!response.ok) {
                throw new Error('Payment could not be recorded.');
            }

            const data = (await response.json()) as { payment_id: number };
            onClose();
            router.visit(
                overviewIndex({ query: { receipt: data.payment_id } }).url,
            );
        } catch {
            enqueueOfflinePayment(
                { ...payload, recorded_offline_at: new Date().toISOString() },
                display,
            );
            toast.success(t('offline.saved'));
            onClose();
        } finally {
            setSubmitting(false);
        }
    }

    const showReference = form.data.method !== 'cash';

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('sheet.record_payment')}
            description={`${context.tenant_name} · ${context.unit_name ?? context.property_name ?? 'Unit'}`}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: submitting
                                ? t('sheet.recording')
                                : t('sheet.record'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-payment-form',
                            disabled: submitting,
                        },
                    ]}
                />
            }
        >
            <form
                id="simple-payment-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="rounded-xl border border-border bg-muted/40 p-4">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        {context.period_label}
                    </p>
                    <div className="mt-1 flex items-end justify-between gap-3">
                        <div>
                            <p className="font-medium">{context.tenant_name}</p>
                            <p className="text-sm text-muted-foreground">
                                {context.unit_name}
                                {context.property_name
                                    ? ` · ${context.property_name}`
                                    : ''}
                            </p>
                        </div>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {formatMoney(context.amount, context.currency)} due
                        </p>
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="simple-payment-amount">Amount</Label>
                    <div className="flex items-center gap-2">
                        <span className="text-sm font-medium text-muted-foreground">
                            {context.currency}
                        </span>
                        <Input
                            id="simple-payment-amount"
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
                    </div>
                    <InputError message={form.errors.amount} />
                </div>

                <div className="grid gap-2">
                    <Label>How did they pay?</Label>
                    <div className="grid grid-cols-4 gap-2">
                        {METHODS.map((method) => (
                            <Button
                                key={method.value}
                                type="button"
                                variant={
                                    form.data.method === method.value
                                        ? 'default'
                                        : 'outline'
                                }
                                size="sm"
                                aria-pressed={form.data.method === method.value}
                                onClick={() =>
                                    form.setData('method', method.value)
                                }
                                className={cn('w-full')}
                            >
                                {t(method.label)}
                            </Button>
                        ))}
                    </div>
                    <InputError message={form.errors.method} />
                </div>

                {showReference && (
                    <div className="grid gap-2">
                        <Label htmlFor="simple-payment-reference">
                            Reference (optional)
                        </Label>
                        <Input
                            id="simple-payment-reference"
                            value={form.data.reference}
                            onChange={(event) =>
                                form.setData('reference', event.target.value)
                            }
                            placeholder="M-Pesa code, bank reference…"
                        />
                        <InputError message={form.errors.reference} />
                    </div>
                )}

                <div className="grid gap-2">
                    <Label htmlFor="simple-payment-date">Paid on</Label>
                    <div className="relative">
                        <CalendarDays className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            id="simple-payment-date"
                            type="date"
                            value={form.data.paid_on}
                            onChange={(event) =>
                                form.setData('paid_on', event.target.value)
                            }
                            className="pl-9"
                        />
                    </div>
                    <InputError message={form.errors.paid_on} />
                </div>

                <div className="flex items-start gap-2 rounded-lg border border-border p-3 text-xs text-muted-foreground">
                    <Banknote className="mt-0.5 size-4 shrink-0" />
                    <p>
                        This records the payment against {context.tenant_name}
                        &apos;s lease. The receipt appears next.
                    </p>
                </div>
            </form>
        </ResponsiveOverlay>
    );
}
