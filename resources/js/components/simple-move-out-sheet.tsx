import { useForm } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format-money';
import { moveOut as moveOutOccupant } from '@/routes/tenant/occupants';

export type SimpleMoveOutContext = {
    occupant_id: number;
    name: string;
    property_name: string | null;
    property_slug: string | null;
    unit_names: string[];
    deposit: string;
    outstanding: string;
    currency: string;
};

type Props = {
    open: boolean;
    onClose: () => void;
    context: SimpleMoveOutContext;
};

export function SimpleMoveOutSheet({ open, onClose, context }: Props) {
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

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={`Move out ${context.name}`}
            description="This ends the tenancy and frees the unit. The record stays in history."
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing ? 'Moving out…' : 'Move out',
                            tone: 'danger',
                            type: 'submit',
                            form: 'simple-move-out-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="simple-move-out-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="rounded-xl border border-status-warning-bg bg-status-warning-bg p-3 text-sm text-status-warning-fg">
                    <div className="flex gap-2">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <p>
                            The active lease ends, the unit becomes vacant, and
                            any deposit refund is filed automatically.
                        </p>
                    </div>
                </div>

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
                        <dt className="text-muted-foreground">Deposit held</dt>
                        <dd className="text-right font-medium tabular-nums">
                            {formatMoney(context.deposit, context.currency)}
                        </dd>
                    </div>
                    <div className="flex justify-between gap-4 px-4 py-3">
                        <dt className="text-muted-foreground">Outstanding</dt>
                        <dd className="text-right font-medium tabular-nums">
                            {formatMoney(context.outstanding, context.currency)}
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
        </ResponsiveOverlay>
    );
}
