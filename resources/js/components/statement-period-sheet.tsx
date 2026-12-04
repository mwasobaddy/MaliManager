import { router } from '@inertiajs/react';
import { useState } from 'react';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { close as closePeriod } from '@/routes/tenant/statements/period';
import { reopen as reopenPeriod } from '@/routes/tenant/statements/period';

type Preview = {
    tenants: number;
    charges: string;
    paid: string;
    arrears: string;
    warnings: string[];
};

type Props = {
    open: boolean;
    mode: 'close' | 'reopen';
    period: { year: number; month: number; label: string };
    preview: Preview;
    currency: string;
    onClose: () => void;
};

export function StatementPeriodSheet({
    open,
    mode,
    period,
    preview,
    currency,
    onClose,
}: Props) {
    const t = useT();
    const [processing, setProcessing] = useState(false);

    function submit() {
        setProcessing(true);

        router.post(
            mode === 'close' ? closePeriod().url : reopenPeriod().url,
            { year: period.year, month: period.month },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onFinish: () => setProcessing(false),
            },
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
            title={
                mode === 'close'
                    ? t('statement.period_close_title', {
                          month: period.label,
                      })
                    : t('statement.period_reopen_title', {
                          month: period.label,
                      })
            }
            description={
                mode === 'close'
                    ? t('statement.period_close_body', {
                          month: period.label,
                      })
                    : t('statement.period_reopen_body', {
                          month: period.label,
                      })
            }
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: processing
                                ? mode === 'close'
                                    ? t('statement.period_closing')
                                    : t('statement.period_reopening')
                                : mode === 'close'
                                  ? t('statement.close_confirm')
                                  : t('statement.reopen_confirm'),
                            tone: mode === 'close' ? 'primary' : 'danger',
                            type: 'button',
                            onClick: submit,
                            disabled: processing,
                        },
                    ]}
                />
            }
        >
            <div className="space-y-3 pb-4">
                {mode === 'close' && (
                    <div className="divide-y divide-border rounded-lg border border-border text-sm">
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <span className="text-muted-foreground">
                                {t('owner.tenants')}
                            </span>
                            <span className="font-medium tabular-nums">
                                {preview.tenants}
                            </span>
                        </div>
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <span className="text-muted-foreground">
                                {t('statement.charges')}
                            </span>
                            <span className="tabular-nums">
                                {formatMoney(preview.charges, currency)}
                            </span>
                        </div>
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <span className="text-muted-foreground">
                                {t('statement.paid')}
                            </span>
                            <span className="tabular-nums">
                                {formatMoney(preview.paid, currency)}
                            </span>
                        </div>
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <span className="text-muted-foreground">
                                {t('statement.closing')}
                            </span>
                            <span className="font-medium tabular-nums">
                                {formatMoney(preview.arrears, currency)}
                            </span>
                        </div>
                    </div>
                )}

                {mode === 'close' && preview.warnings.length > 0 && (
                    <ul className="border-status-warning-border space-y-1 rounded-lg border bg-status-warning-bg p-3 text-sm text-status-warning-fg">
                        {preview.warnings.map((warning) => (
                            <li key={warning}>{warning}</li>
                        ))}
                    </ul>
                )}

                <p className="text-sm text-muted-foreground">
                    {mode === 'close'
                        ? t('statement.period_close_hint')
                        : t('statement.period_reopen_hint')}
                </p>
            </div>
        </ResponsiveOverlay>
    );
}
