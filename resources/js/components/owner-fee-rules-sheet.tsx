import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import type { OwnerRecipientOptions } from '@/components/owner-recipients-sheet';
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
import { useT } from '@/lib/i18n';
import { feeRules as feeRulesRoute } from '@/routes/tenant/owner-statements';

type Rule = {
    currency: string;
    from: string;
    until: string;
    percent: string;
    fixed: string;
    vat_percent: string;
    minimum: string;
};

type Props = {
    open: boolean;
    onClose: () => void;
    options: OwnerRecipientOptions;
};

function emptyRule(): Rule {
    return {
        currency: 'ALL',
        from: new Date().toISOString().slice(0, 10),
        until: '',
        percent: '0.00',
        fixed: '0.00',
        vat_percent: '0.00',
        minimum: '0.00',
    };
}

export function OwnerFeeRulesSheet({ open, onClose, options }: Props) {
    const t = useT();
    const form = useForm<{ property_id: number; rules: Rule[] }>({
        property_id: options.properties[0]?.id ?? 0,
        rules: [emptyRule()],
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
            rules:
                selected.terms.rules.length > 0
                    ? selected.terms.rules.map((rule) => ({
                          currency: rule.currency ?? 'ALL',
                          from: rule.from ?? '',
                          until: rule.until ?? '',
                          percent: rule.percent,
                          fixed: rule.fixed,
                          vat_percent: rule.vat_percent,
                          minimum: rule.minimum,
                      }))
                    : [emptyRule()],
        });
        form.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, form.data.property_id]);

    function updateRule(index: number, key: keyof Rule, value: string) {
        const rules = form.data.rules.map((rule, position) =>
            position === index ? { ...rule, [key]: value } : rule,
        );
        form.setData('rules', rules);
    }

    function addRule() {
        form.setData('rules', [...form.data.rules, emptyRule()]);
    }

    function removeRule(index: number) {
        if (form.data.rules.length === 1) {
            return;
        }

        form.setData(
            'rules',
            form.data.rules.filter((_, position) => position !== index),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            rules: data.rules.map((rule) => ({
                ...rule,
                currency: rule.currency === 'ALL' ? null : rule.currency,
            })),
        }));
        form.put(feeRulesRoute().url, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    const errors = form.errors as Record<string, string>;

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('owner.fee_rules_title')}
            description={t('owner.fee_rules_description')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('owner.fee_rules_saving')
                                : t('owner.fee_rules_save'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'owner-fee-rules-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="owner-fee-rules-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="fee-rules-property">
                        {t('owner.recipients_property')}
                    </Label>
                    <Select
                        value={String(form.data.property_id)}
                        onValueChange={(value) =>
                            form.setData('property_id', Number(value))
                        }
                    >
                        <SelectTrigger id="fee-rules-property">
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
                    <InputError message={form.errors.property_id} />
                </div>

                {form.data.rules.map((rule, index) => (
                    <div
                        key={index}
                        className="space-y-3 rounded-lg border border-border p-3"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-medium">
                                {t('owner.fee_rule', { number: index + 1 })}
                            </p>
                            {form.data.rules.length > 1 && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => removeRule(index)}
                                >
                                    <Trash2 className="size-4" />
                                    {t('owner.remove_rule')}
                                </Button>
                            )}
                        </div>

                        <div className="grid gap-2 sm:grid-cols-2">
                            <div className="grid gap-1">
                                <Label>{t('owner.rule_currency')}</Label>
                                <Select
                                    value={rule.currency}
                                    onValueChange={(value) =>
                                        updateRule(index, 'currency', value)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="ALL">
                                            {t('owner.rule_all_currencies')}
                                        </SelectItem>
                                        {(selected?.currencies ?? []).map(
                                            (currency) => (
                                                <SelectItem
                                                    key={currency}
                                                    value={currency}
                                                >
                                                    {currency}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-1">
                                <Label>{t('owner.rule_from')}</Label>
                                <Input
                                    type="date"
                                    value={rule.from}
                                    onChange={(event) =>
                                        updateRule(
                                            index,
                                            'from',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors[`rules.${index}.from`]}
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label>{t('owner.rule_until')}</Label>
                                <Input
                                    type="date"
                                    value={rule.until}
                                    min={rule.from}
                                    onChange={(event) =>
                                        updateRule(
                                            index,
                                            'until',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={errors[`rules.${index}.until`]}
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label>{t('owner.rule_percent')}</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    value={rule.percent}
                                    onChange={(event) =>
                                        updateRule(
                                            index,
                                            'percent',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label>{t('owner.rule_fixed')}</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={rule.fixed}
                                    onChange={(event) =>
                                        updateRule(
                                            index,
                                            'fixed',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label>{t('owner.rule_vat')}</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    value={rule.vat_percent}
                                    onChange={(event) =>
                                        updateRule(
                                            index,
                                            'vat_percent',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label>{t('owner.rule_minimum')}</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={rule.minimum}
                                    onChange={(event) =>
                                        updateRule(
                                            index,
                                            'minimum',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                        </div>
                    </div>
                ))}

                <div className="flex items-center justify-between gap-3">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={addRule}
                    >
                        <Plus className="size-4" />
                        {t('owner.add_rule')}
                    </Button>
                    <p className="text-right text-xs text-muted-foreground">
                        {t('owner.rule_hint')}
                    </p>
                </div>
            </form>
        </ResponsiveOverlay>
    );
}
