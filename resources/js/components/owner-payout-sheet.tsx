import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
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
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import { payouts as payoutsRoute } from '@/routes/tenant/owner-statements';

export type OwnerPayout = {
    id: number;
    property_id: number;
    currency: string;
    amount: string;
    method: string;
    reference: string | null;
    status: string;
    paid_on: string | null;
    notes: string | null;
};

export type PayoutProperty = {
    id: number;
    name: string;
    sections: Array<{
        currency: string;
        distribution: string;
        payouts: OwnerPayout[];
    }>;
};

type Props = {
    open: boolean;
    onClose: () => void;
    period: { year: number; month: number; label: string };
    properties: PayoutProperty[];
    initial: { propertyId: number; currency: string } | null;
};

const METHODS = ['bank', 'cash', 'mpesa', 'cheque', 'other'];
const STATUSES = ['paid', 'pending', 'cancelled'];

export function OwnerPayoutSheet({
    open,
    onClose,
    period,
    properties,
    initial,
}: Props) {
    const t = useT();
    const firstProperty = properties[0];
    const form = useForm<{
        property_id: number;
        currency: string;
        amount: string;
        method: string;
        reference: string;
        status: string;
        paid_on: string;
        notes: string;
    }>({
        property_id: firstProperty?.id ?? 0,
        currency: firstProperty?.sections[0]?.currency ?? 'KES',
        amount: firstProperty?.sections[0]?.distribution ?? '0.00',
        method: 'bank',
        reference: '',
        status: 'paid',
        paid_on: new Date().toISOString().slice(0, 10),
        notes: '',
    });

    const selectedProperty = properties.find(
        (property) => property.id === form.data.property_id,
    );
    const selectedSection = selectedProperty?.sections.find(
        (section) => section.currency === form.data.currency,
    );

    useEffect(() => {
        if (!open) {
            return;
        }

        const propertyId = initial?.propertyId ?? firstProperty?.id ?? 0;
        const property = properties.find((item) => item.id === propertyId);
        const currency =
            initial?.currency ??
            property?.sections[0]?.currency ??
            firstProperty?.sections[0]?.currency ??
            'KES';
        const section = property?.sections.find(
            (item) => item.currency === currency,
        );
        const paid = (section?.payouts ?? [])
            .filter((payout) => payout.status === 'paid')
            .reduce((total, payout) => total + Number(payout.amount), 0);
        const remaining = Math.max(
            0,
            Number(section?.distribution ?? 0) - paid,
        );

        form.setData({
            property_id: propertyId,
            currency,
            amount: remaining.toFixed(2),
            method: 'bank',
            reference: '',
            status: 'paid',
            paid_on: new Date().toISOString().slice(0, 10),
            notes: '',
        });
        form.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, initial?.propertyId, initial?.currency]);

    function chooseProperty(value: string) {
        const property = properties.find((item) => item.id === Number(value));
        const section = property?.sections[0];
        const paid = (section?.payouts ?? [])
            .filter((payout) => payout.status === 'paid')
            .reduce((total, payout) => total + Number(payout.amount), 0);
        const remaining = Math.max(
            0,
            Number(section?.distribution ?? 0) - paid,
        );

        form.setData({
            ...form.data,
            property_id: Number(value),
            currency: section?.currency ?? 'KES',
            amount: remaining.toFixed(2),
            method: 'bank',
            reference: '',
            status: 'paid',
            paid_on: new Date().toISOString().slice(0, 10),
            notes: '',
        });
    }

    function chooseCurrency(value: string) {
        const section = selectedProperty?.sections.find(
            (item) => item.currency === value,
        );
        const paid = (section?.payouts ?? [])
            .filter((payout) => payout.status === 'paid')
            .reduce((total, payout) => total + Number(payout.amount), 0);
        const remaining = Math.max(
            0,
            Number(section?.distribution ?? 0) - paid,
        );

        form.setData({
            ...form.data,
            currency: value,
            amount: remaining.toFixed(2),
            method: 'bank',
            reference: '',
            status: 'paid',
            paid_on: new Date().toISOString().slice(0, 10),
            notes: '',
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(payoutsRoute().url, {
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
            title={t('owner.payout_title', { month: period.label })}
            description={t('owner.payout_description')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('owner.payout_saving')
                                : t('owner.payout_save'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'owner-payout-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="owner-payout-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="grid gap-2 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label>{t('owner.recipients_property')}</Label>
                        <Select
                            value={String(form.data.property_id)}
                            onValueChange={chooseProperty}
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {properties.map((property) => (
                                    <SelectItem
                                        key={property.id}
                                        value={String(property.id)}
                                    >
                                        {property.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('owner.payout_currency')}</Label>
                        <Select
                            value={form.data.currency}
                            onValueChange={chooseCurrency}
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {selectedProperty?.sections.map((section) => (
                                    <SelectItem
                                        key={section.currency}
                                        value={section.currency}
                                    >
                                        {section.currency}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div className="grid gap-2 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label>{t('owner.payout_amount')}</Label>
                        <Input
                            type="number"
                            min="0"
                            step="0.01"
                            value={form.data.amount}
                            onChange={(event) =>
                                form.setData('amount', event.target.value)
                            }
                        />
                        {selectedSection && (
                            <p className="text-xs text-muted-foreground">
                                {t('owner.payout_distribution', {
                                    amount: selectedSection.distribution,
                                    currency: selectedSection.currency,
                                })}
                            </p>
                        )}
                        <InputError message={form.errors.amount} />
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('owner.payout_method')}</Label>
                        <Select
                            value={form.data.method}
                            onValueChange={(value) =>
                                form.setData('method', value)
                            }
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {METHODS.map((method) => (
                                    <SelectItem key={method} value={method}>
                                        {method}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div className="grid gap-2 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label>{t('owner.payout_status')}</Label>
                        <Select
                            value={form.data.status}
                            onValueChange={(value) =>
                                form.setData('status', value)
                            }
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {STATUSES.map((status) => (
                                    <SelectItem key={status} value={status}>
                                        {status}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('owner.payout_date')}</Label>
                        <Input
                            type="date"
                            value={form.data.paid_on}
                            onChange={(event) =>
                                form.setData('paid_on', event.target.value)
                            }
                        />
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label>{t('owner.payout_reference')}</Label>
                    <Input
                        value={form.data.reference}
                        maxLength={255}
                        onChange={(event) =>
                            form.setData('reference', event.target.value)
                        }
                    />
                </div>

                <div className="grid gap-2">
                    <Label>{t('owner.payout_notes')}</Label>
                    <Textarea
                        value={form.data.notes}
                        rows={3}
                        maxLength={2000}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </div>
            </form>
        </ResponsiveOverlay>
    );
}
