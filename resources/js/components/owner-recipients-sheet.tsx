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
import { recipients as recipientsRoute } from '@/routes/tenant/owner-statements';

type Recipient = { channel: string; address: string };

export type OwnerRecipientOptions = {
    organization: Recipient[];
    properties: Array<{
        id: number;
        name: string;
        raw: string[];
        effective: Recipient[];
        management_fee_percent: string;
        currencies: string[];
        terms: {
            rules: Array<{
                currency: string | null;
                from: string | null;
                until: string | null;
                percent: string;
                fixed: string;
                vat_percent: string;
                minimum: string;
            }>;
            reserve: string;
            reserve_target: string;
            reserve_release: string;
            opening_balance: string;
            reserve_terms: Record<
                string,
                { reserve: string; target: string; release: string }
            >;
        };
    }>;
};

type Props = {
    open: boolean;
    onClose: () => void;
    options: OwnerRecipientOptions;
};

export function OwnerRecipientsSheet({ open, onClose, options }: Props) {
    const t = useT();
    const form = useForm<{
        property_id: number;
        recipients: string;
        reserve_currency: string;
        owner_reserve: string;
        owner_reserve_target: string;
        owner_reserve_release: string;
        owner_opening_balance: string;
    }>({
        property_id: options.properties[0]?.id ?? 0,
        recipients: '',
        reserve_currency: options.properties[0]?.currencies[0] ?? 'KES',
        owner_reserve: '0.00',
        owner_reserve_target: '0.00',
        owner_reserve_release: '0.00',
        owner_opening_balance: '0.00',
    });

    const selected = options.properties.find(
        (property) => property.id === form.data.property_id,
    );

    useEffect(() => {
        if (!open || !selected) {
            return;
        }

        const currency = selected.currencies[0] ?? form.data.reserve_currency;
        const reserve = selected.terms.reserve_terms[currency] ?? {
            reserve: selected.terms.reserve,
            target: selected.terms.reserve_target,
            release: selected.terms.reserve_release,
        };

        form.setData({
            property_id: selected.id,
            recipients: selected.raw.join('\n'),
            reserve_currency: currency,
            owner_reserve: reserve.reserve,
            owner_reserve_target: reserve.target,
            owner_reserve_release: reserve.release,
            owner_opening_balance: selected.terms.opening_balance,
        });
        form.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, form.data.property_id]);

    const fallback = options.organization
        .map((recipient) => recipient.address)
        .join(', ');

    function submit(event: FormEvent) {
        event.preventDefault();
        form.put(recipientsRoute().url, {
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
            title={t('owner.settings_title')}
            description={t('owner.settings_description')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('owner.recipients_saving')
                                : t('owner.settings_save'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'owner-recipients-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="owner-recipients-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="recipients-property">
                        {t('owner.recipients_property')}
                    </Label>
                    <Select
                        value={String(form.data.property_id)}
                        onValueChange={(value) =>
                            form.setData('property_id', Number(value))
                        }
                    >
                        <SelectTrigger id="recipients-property">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {options.properties.map((property) => (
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
                    <Label htmlFor="recipients-list">
                        {t('owner.recipients_label')}
                    </Label>
                    <Textarea
                        id="recipients-list"
                        value={form.data.recipients}
                        rows={5}
                        maxLength={2000}
                        placeholder={fallback}
                        onChange={(event) =>
                            form.setData('recipients', event.target.value)
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        {t('owner.recipients_hint')}
                    </p>
                    {fallback && (
                        <p className="text-xs text-muted-foreground">
                            {t('owner.recipients_fallback', { list: fallback })}
                        </p>
                    )}
                    <InputError message={form.errors.recipients} />
                    <InputError message={form.errors.property_id} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="reserve-currency">
                        {t('owner.payout_currency')}
                    </Label>
                    <Select
                        value={form.data.reserve_currency}
                        onValueChange={(value) => {
                            const reserve = selected?.terms.reserve_terms[
                                value
                            ] ?? {
                                reserve: selected?.terms.reserve ?? '0.00',
                                target:
                                    selected?.terms.reserve_target ?? '0.00',
                                release:
                                    selected?.terms.reserve_release ?? '0.00',
                            };

                            form.setData({
                                ...form.data,
                                reserve_currency: value,
                                owner_reserve: reserve.reserve,
                                owner_reserve_target: reserve.target,
                                owner_reserve_release: reserve.release,
                            });
                        }}
                    >
                        <SelectTrigger id="reserve-currency">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {(selected?.currencies.length ?? 0) > 0 ? (
                                selected?.currencies.map((currency) => (
                                    <SelectItem key={currency} value={currency}>
                                        {currency}
                                    </SelectItem>
                                ))
                            ) : (
                                <SelectItem value="KES">KES</SelectItem>
                            )}
                        </SelectContent>
                    </Select>
                </div>

                <div className="grid gap-2 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="owner-reserve">
                            {t('owner.reserve')}
                        </Label>
                        <Input
                            id="owner-reserve"
                            type="number"
                            min="0"
                            step="0.01"
                            inputMode="decimal"
                            value={form.data.owner_reserve}
                            onChange={(event) =>
                                form.setData(
                                    'owner_reserve',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="owner-reserve-target">
                            {t('owner.reserve_target')}
                        </Label>
                        <Input
                            id="owner-reserve-target"
                            type="number"
                            min="0"
                            step="0.01"
                            inputMode="decimal"
                            value={form.data.owner_reserve_target}
                            onChange={(event) =>
                                form.setData(
                                    'owner_reserve_target',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="owner-reserve-release">
                            {t('owner.reserve_release')}
                        </Label>
                        <Input
                            id="owner-reserve-release"
                            type="number"
                            min="0"
                            step="0.01"
                            inputMode="decimal"
                            value={form.data.owner_reserve_release}
                            onChange={(event) =>
                                form.setData(
                                    'owner_reserve_release',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="owner-opening">
                            {t('owner.opening_balance')}
                        </Label>
                        <Input
                            id="owner-opening"
                            type="number"
                            step="0.01"
                            inputMode="decimal"
                            value={form.data.owner_opening_balance}
                            onChange={(event) =>
                                form.setData(
                                    'owner_opening_balance',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                </div>
                <InputError message={form.errors.owner_reserve} />
                <InputError message={form.errors.owner_reserve_target} />
                <InputError message={form.errors.owner_reserve_release} />
                <InputError message={form.errors.owner_opening_balance} />
            </form>
        </ResponsiveOverlay>
    );
}
