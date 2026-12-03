import { useForm } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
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
import { store as storePlan } from '@/routes/tenant/payment-plans';

type Props = {
    leaseId: number;
    tenantName: string;
    unitName: string | null;
    outstanding: string;
    currency: string;
    open: boolean;
    onClose: () => void;
};

const OPTIONS = [2, 3, 4, 6, 12];

export function SimplePaymentPlanSheet({
    leaseId,
    tenantName,
    unitName,
    outstanding,
    currency,
    open,
    onClose,
}: Props) {
    const t = useT();
    const form = useForm({
        lease_id: leaseId,
        installments: '3',
        starts_on: new Date().toISOString().slice(0, 10),
        note: '',
    });

    const count = Number(form.data.installments || 1);
    const perInstallment = (Number(outstanding) / count).toFixed(2);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(storePlan().url, {
            preserveScroll: true,
            onSuccess: onClose,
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
            title={t('plan.title')}
            description={`${tenantName}${unitName ? ` · ${unitName}` : ''}`}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('plan.creating')
                                : t('plan.create'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-plan-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="simple-plan-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="rounded-xl border border-border bg-muted/40 p-4">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        {t('tenant.balance_due')}
                    </p>
                    <p className="mt-1 text-2xl font-semibold tabular-nums">
                        {formatMoney(outstanding, currency)}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {t('plan.subtitle')}
                    </p>
                </div>

                <div className="grid gap-2">
                    <Label>{t('plan.installments')}</Label>
                    <Select
                        value={form.data.installments}
                        onValueChange={(value) =>
                            form.setData('installments', value)
                        }
                    >
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {OPTIONS.map((option) => (
                                <SelectItem key={option} value={String(option)}>
                                    {option} {t('plan.months')}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.installments} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="plan-starts-on">
                        {t('plan.starts_on')}
                    </Label>
                    <Input
                        id="plan-starts-on"
                        type="date"
                        value={form.data.starts_on}
                        onChange={(event) =>
                            form.setData('starts_on', event.target.value)
                        }
                    />
                    <InputError message={form.errors.starts_on} />
                </div>

                <div className="flex items-center justify-between rounded-lg bg-brand-primary-100 px-3 py-2 text-sm text-primary-text">
                    <span className="flex items-center gap-2">
                        <CalendarClock className="size-4" />
                        {t('plan.per_month')}
                    </span>
                    <span className="font-semibold tabular-nums">
                        {formatMoney(perInstallment, currency)}
                    </span>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="plan-note">
                        {t('plan.note')}{' '}
                        <span className="font-normal text-muted-foreground">
                            ({t('common.optional')})
                        </span>
                    </Label>
                    <textarea
                        id="plan-note"
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                        rows={2}
                        className="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <InputError message={form.errors.note} />
                </div>
            </form>
        </ResponsiveOverlay>
    );
}
