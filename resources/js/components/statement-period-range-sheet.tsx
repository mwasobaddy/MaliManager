import { router } from '@inertiajs/react';
import { useState } from 'react';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';
import { closeRange } from '@/routes/tenant/statements/period';

type Props = {
    open: boolean;
    period: { year: number; month: number; label: string };
    onClose: () => void;
};

function monthValue(year: number, month: number, offset: number): string {
    const date = new Date(year, month - 1 + offset, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

export function StatementPeriodRangeSheet({ open, period, onClose }: Props) {
    const t = useT();
    const [from, setFrom] = useState(monthValue(period.year, period.month, -5));
    const [to, setTo] = useState(monthValue(period.year, period.month, 0));
    const [processing, setProcessing] = useState(false);

    function submit() {
        const [fromYear, fromMonth] = from.split('-').map(Number);
        const [toYear, toMonth] = to.split('-').map(Number);

        setProcessing(true);

        router.post(
            closeRange().url,
            {
                from_year: fromYear,
                from_month: fromMonth,
                to_year: toYear,
                to_month: toMonth,
            },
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
            title={t('statement.bulk_close_title')}
            description={t('statement.bulk_close_body')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: processing
                                ? t('statement.bulk_closing')
                                : t('statement.bulk_close_confirm'),
                            tone: 'primary',
                            type: 'button',
                            onClick: submit,
                            disabled: processing,
                        },
                    ]}
                />
            }
        >
            <form
                className="space-y-4 pb-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <div className="grid gap-2 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="bulk-close-from">
                            {t('statement.bulk_close_from')}
                        </Label>
                        <Input
                            id="bulk-close-from"
                            type="month"
                            value={from}
                            max={to}
                            onChange={(event) => setFrom(event.target.value)}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bulk-close-to">
                            {t('statement.bulk_close_to')}
                        </Label>
                        <Input
                            id="bulk-close-to"
                            type="month"
                            value={to}
                            min={from}
                            onChange={(event) => setTo(event.target.value)}
                        />
                    </div>
                </div>

                <p className="text-sm text-muted-foreground">
                    {t('statement.bulk_close_hint')}
                </p>
            </form>
        </ResponsiveOverlay>
    );
}
