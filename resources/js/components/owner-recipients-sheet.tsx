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
        management_fee_percent: string;
    }>({
        property_id: options.properties[0]?.id ?? 0,
        recipients: '',
        management_fee_percent: '0.00',
    });

    const selected = options.properties.find(
        (property) => property.id === form.data.property_id,
    );

    useEffect(() => {
        if (!open || !selected) {
            return;
        }

        form.setData({
            property_id: selected.id,
            recipients: selected.raw.join('\n'),
            management_fee_percent: selected.management_fee_percent,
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
                    <Label htmlFor="management-fee">
                        {t('owner.management_fee')}
                    </Label>
                    <Input
                        id="management-fee"
                        type="number"
                        min="0"
                        max="100"
                        step="0.01"
                        inputMode="decimal"
                        value={form.data.management_fee_percent}
                        onChange={(event) =>
                            form.setData(
                                'management_fee_percent',
                                event.target.value,
                            )
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        {t('owner.management_fee_hint')}
                    </p>
                    <InputError message={form.errors.management_fee_percent} />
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
            </form>
        </ResponsiveOverlay>
    );
}
