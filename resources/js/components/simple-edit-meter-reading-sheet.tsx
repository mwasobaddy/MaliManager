import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';
import { update as updateReading } from '@/routes/tenant/meter-readings';

export type MeterReadingRow = {
    id: number;
    date: string | null;
    name: string;
    unit_name: string | null;
    tenant_name: string | null;
    previous_reading: string;
    current_reading: string;
    is_reset: boolean;
    consumption: string;
    rate: string;
    amount: string;
    currency: string;
};

type Props = {
    reading: MeterReadingRow;
    open: boolean;
    onClose: () => void;
};

export function SimpleEditMeterReadingSheet({ reading, open, onClose }: Props) {
    const t = useT();
    const form = useForm({
        current_reading: reading.current_reading,
        rate: reading.rate,
        read_on: reading.date ?? '',
        is_reset: reading.is_reset,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.put(updateReading(reading.id).url, {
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
            title={t('meter.edit_reading')}
            description={`${reading.unit_name ?? 'Unit'} · ${reading.name}`}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('meter.saving')
                                : t('meter.save_readings'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-edit-reading-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="simple-edit-reading-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="edit-current">{t('meter.current')}</Label>
                    <Input
                        id="edit-current"
                        type="number"
                        min="0"
                        step="0.01"
                        inputMode="decimal"
                        value={form.data.current_reading}
                        onChange={(event) =>
                            form.setData('current_reading', event.target.value)
                        }
                    />
                    <InputError message={form.errors.current_reading} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="edit-rate">{t('meter.rate')}</Label>
                    <Input
                        id="edit-rate"
                        type="number"
                        min="0.01"
                        step="0.01"
                        inputMode="decimal"
                        value={form.data.rate}
                        onChange={(event) =>
                            form.setData('rate', event.target.value)
                        }
                    />
                    <InputError message={form.errors.rate} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="edit-read-on">{t('meter.read_on')}</Label>
                    <Input
                        id="edit-read-on"
                        type="date"
                        value={form.data.read_on}
                        onChange={(event) =>
                            form.setData('read_on', event.target.value)
                        }
                    />
                    <InputError message={form.errors.read_on} />
                </div>

                <label className="flex items-start gap-2 rounded-lg border border-border p-3 text-sm">
                    <input
                        type="checkbox"
                        checked={form.data.is_reset}
                        onChange={(event) =>
                            form.setData('is_reset', event.target.checked)
                        }
                        className="mt-0.5 size-4 accent-primary"
                    />
                    <span>
                        <span className="block font-medium">
                            {t('meter.meter_replaced')}
                        </span>
                        <span className="block text-xs text-muted-foreground">
                            {t('meter.meter_replaced_hint')}
                        </span>
                    </span>
                </label>
            </form>
        </ResponsiveOverlay>
    );
}
