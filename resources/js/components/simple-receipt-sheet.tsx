import { CheckCircle2, MessageCircle, Printer } from 'lucide-react';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Badge } from '@/components/ui/badge';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';

export type SimpleReceipt = {
    id: number;
    tenant_name: string;
    property_name: string | null;
    unit_name: string | null;
    amount: string;
    currency: string;
    paid_on: string | null;
    period_start: string | null;
    period_end: string | null;
    method: string;
    reference: string | null;
    status: string;
    notes: string | null;
    receipt_url: string;
};

type Props = {
    receipt: SimpleReceipt;
    open: boolean;
    onClose: () => void;
};

function methodLabel(method: string): string {
    return method
        .split(/[-_]/)
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

export function SimpleReceiptSheet({ receipt, open, onClose }: Props) {
    const t = useT();
    const period =
        receipt.period_start && receipt.period_end
            ? `${receipt.period_start} → ${receipt.period_end}`
            : (receipt.period_start ?? null);

    function share() {
        const lines = [
            `Rent receipt #${receipt.id}`,
            `${receipt.tenant_name}${receipt.unit_name ? ` · ${receipt.unit_name}` : ''}`,
            `${formatMoney(receipt.amount, receipt.currency)}${period ? ` for ${period}` : ''}`,
            receipt.paid_on ? `Paid ${receipt.paid_on}` : null,
            `Method: ${methodLabel(receipt.method)}`,
            receipt.reference ? `Reference: ${receipt.reference}` : null,
        ].filter(Boolean);

        window.open(
            `https://wa.me/?text=${encodeURIComponent(lines.join('\n'))}`,
            '_blank',
            'noopener,noreferrer',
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
            title={t('sheet.payment_recorded')}
            description={t('sheet.receipt_hint')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    cancelLabel="Close"
                    actions={[
                        {
                            label: t('sheet.print'),
                            tone: 'secondary',
                            icon: <Printer className="size-4" />,
                            onClick: () =>
                                window.open(
                                    receipt.receipt_url,
                                    '_blank',
                                    'noopener,noreferrer',
                                ),
                        },
                        {
                            label: t('sheet.share_whatsapp'),
                            tone: 'primary',
                            icon: <MessageCircle className="size-4" />,
                            onClick: share,
                        },
                    ]}
                />
            }
        >
            <div className="pb-4">
                <div className="flex items-center gap-2 rounded-xl border border-status-success-bg bg-status-success-bg px-4 py-3 text-status-success-fg">
                    <CheckCircle2 className="size-5" />
                    <div>
                        <p className="font-medium">Payment received</p>
                        <p className="text-sm opacity-80">
                            Receipt #{String(receipt.id).padStart(5, '0')}
                        </p>
                    </div>
                </div>

                <div className="mt-4 rounded-xl border border-border p-4">
                    <p className="text-sm text-muted-foreground">Amount</p>
                    <p className="text-3xl font-semibold tracking-tight">
                        {formatMoney(receipt.amount, receipt.currency)}
                    </p>
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <Badge variant="success">
                            <CheckCircle2 className="size-3" />
                            {receipt.status}
                        </Badge>
                        <span className="text-sm text-muted-foreground">
                            {methodLabel(receipt.method)}
                            {receipt.paid_on ? ` · ${receipt.paid_on}` : ''}
                        </span>
                    </div>
                </div>

                <dl className="mt-4 divide-y divide-border text-sm">
                    <div className="flex justify-between gap-4 py-2">
                        <dt className="text-muted-foreground">Tenant</dt>
                        <dd className="text-right font-medium">
                            {receipt.tenant_name}
                        </dd>
                    </div>
                    <div className="flex justify-between gap-4 py-2">
                        <dt className="text-muted-foreground">Unit</dt>
                        <dd className="text-right font-medium">
                            {receipt.unit_name ?? '—'}
                        </dd>
                    </div>
                    {receipt.property_name && (
                        <div className="flex justify-between gap-4 py-2">
                            <dt className="text-muted-foreground">House</dt>
                            <dd className="text-right font-medium">
                                {receipt.property_name}
                            </dd>
                        </div>
                    )}
                    {period && (
                        <div className="flex justify-between gap-4 py-2">
                            <dt className="text-muted-foreground">Rent for</dt>
                            <dd className="text-right font-medium">{period}</dd>
                        </div>
                    )}
                    {receipt.reference && (
                        <div className="flex justify-between gap-4 py-2">
                            <dt className="text-muted-foreground">Reference</dt>
                            <dd className="text-right font-medium">
                                {receipt.reference}
                            </dd>
                        </div>
                    )}
                </dl>
            </div>
        </ResponsiveOverlay>
    );
}
