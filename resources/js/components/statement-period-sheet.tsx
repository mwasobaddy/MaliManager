import { router } from '@inertiajs/react';
import { useState } from 'react';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { useT } from '@/lib/i18n';
import { close as closePeriod } from '@/routes/tenant/statements/period';
import { reopen as reopenPeriod } from '@/routes/tenant/statements/period';

type Props = {
    open: boolean;
    mode: 'close' | 'reopen';
    period: { year: number; month: number; label: string };
    onClose: () => void;
};

export function StatementPeriodSheet({ open, mode, period, onClose }: Props) {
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
            <p className="pb-4 text-sm text-muted-foreground">
                {mode === 'close'
                    ? t('statement.period_close_hint')
                    : t('statement.period_reopen_hint')}
            </p>
        </ResponsiveOverlay>
    );
}
