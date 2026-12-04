import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';
import { acknowledge } from '@/routes/tenant/inspections';

type Props = {
    open: boolean;
    onClose: () => void;
    propertySlug: string;
    inspection: {
        id: number;
        acknowledged_by_name: string | null;
        acknowledged_at: string | null;
        acknowledgement_notes: string | null;
    };
};

export function InspectionAcknowledgementSheet({
    open,
    onClose,
    propertySlug,
    inspection,
}: Props) {
    const t = useT();
    const form = useForm({
        acknowledged_by_name: inspection.acknowledged_by_name ?? '',
        acknowledged_at:
            inspection.acknowledged_at?.slice(0, 10) ??
            new Date().toISOString().slice(0, 10),
        acknowledgement_notes: inspection.acknowledgement_notes ?? '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(
            acknowledge({
                property: propertySlug,
                inspection: inspection.id,
            }).url,
            { preserveScroll: true, onSuccess: onClose },
        );
    }

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('inspection.acknowledge_title')}
            description={t('inspection.acknowledge_description')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: t('inspection.acknowledge_save'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'inspection-acknowledgement-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="inspection-acknowledgement-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="ack-name">
                        {t('inspection.acknowledged_by')}
                    </Label>
                    <Input
                        id="ack-name"
                        value={form.data.acknowledged_by_name}
                        maxLength={120}
                        onChange={(event) =>
                            form.setData(
                                'acknowledged_by_name',
                                event.target.value,
                            )
                        }
                    />
                    <InputError message={form.errors.acknowledged_by_name} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="ack-date">
                        {t('inspection.acknowledged_at')}
                    </Label>
                    <Input
                        id="ack-date"
                        type="date"
                        value={form.data.acknowledged_at}
                        onChange={(event) =>
                            form.setData('acknowledged_at', event.target.value)
                        }
                    />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="ack-notes">
                        {t('inspection.acknowledgement_notes')}
                    </Label>
                    <Textarea
                        id="ack-notes"
                        value={form.data.acknowledgement_notes}
                        rows={3}
                        maxLength={2000}
                        onChange={(event) =>
                            form.setData(
                                'acknowledgement_notes',
                                event.target.value,
                            )
                        }
                    />
                </div>
            </form>
        </ResponsiveOverlay>
    );
}
