import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { index as ownerStatementsIndex } from '@/routes/tenant/owner-statements';
import { reconciliation } from '@/routes/tenant/owner-statements/payouts';
import { csv } from '@/routes/tenant/owner-statements/payouts/reconciliation';

type Row = {
    property_id: number;
    property: string;
    currency: string;
    distribution: string;
    paid: string;
    pending: string;
    variance: string;
    payouts: number;
    status: string;
};

type Totals = Record<
    string,
    { distribution: string; paid: string; pending: string; variance: string }
>;

type Props = {
    period: { year: number; month: number; label: string };
    rows: Row[];
    totals: Totals;
};

export default function OwnerPayoutReconciliation({
    period,
    rows,
    totals,
}: Props) {
    const t = useT();

    function moveMonth(offset: number) {
        const date = new Date(period.year, period.month - 1 + offset, 1);

        window.location.href = reconciliation({
            query: {
                year: date.getFullYear(),
                month: date.getMonth() + 1,
            },
        }).url;
    }

    return (
        <>
            <Head title={t('owner.reconciliation_title')} />
            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={ownerStatementsIndex()}>
                            <ArrowLeft className="size-4" />
                            {t('owner.title')}
                        </Link>
                    </Button>
                    <div className="mt-2 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {t('owner.reconciliation_title')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('owner.reconciliation_subtitle')}
                            </p>
                        </div>
                        <Button asChild variant="outline">
                            <a
                                href={
                                    csv({
                                        query: {
                                            year: period.year,
                                            month: period.month,
                                        },
                                    }).url
                                }
                            >
                                <Download className="size-4" />
                                {t('owner.reconciliation_export')}
                            </a>
                        </Button>
                    </div>
                </div>

                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        onClick={() => moveMonth(-1)}
                    >
                        <ChevronLeft className="size-4" />
                    </Button>
                    <span className="min-w-32 text-center text-sm font-semibold">
                        {period.label}
                    </span>
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        onClick={() => moveMonth(1)}
                    >
                        <ChevronRight className="size-4" />
                    </Button>
                </div>

                {Object.entries(totals).map(([currency, total]) => (
                    <Card key={currency}>
                        <CardContent className="grid gap-3 pt-6 sm:grid-cols-4">
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    {t('owner.reconciliation_distribution')}
                                </p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatMoney(total.distribution, currency)}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    {t('owner.payout_paid')}
                                </p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatMoney(total.paid, currency)}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    {t('owner.payout_pending')}
                                </p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatMoney(total.pending, currency)}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">
                                    {t('owner.reconciliation_variance')}
                                </p>
                                <p className="mt-1 font-semibold tabular-nums">
                                    {formatMoney(total.variance, currency)}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                ))}

                <div className="overflow-hidden rounded-xl border border-border bg-card">
                    <div className="grid grid-cols-[1fr_auto_auto_auto_auto] gap-2 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground">
                        <span>{t('owner.property')}</span>
                        <span>{t('owner.reconciliation_distribution')}</span>
                        <span>{t('owner.payout_paid')}</span>
                        <span>{t('owner.reconciliation_variance')}</span>
                        <span>{t('owner.payout_status')}</span>
                    </div>
                    {rows.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            {t('owner.reconciliation_empty')}
                        </p>
                    ) : (
                        rows.map((row) => (
                            <div
                                key={`${row.property_id}-${row.currency}`}
                                className="grid grid-cols-[1fr_auto_auto_auto_auto] gap-2 border-t border-border px-3 py-2 text-sm"
                            >
                                <span className="truncate">
                                    {row.property}{' '}
                                    <span className="text-xs text-muted-foreground">
                                        {row.currency}
                                    </span>
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(
                                        row.distribution,
                                        row.currency,
                                    )}
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(row.paid, row.currency)}
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(row.variance, row.currency)}
                                </span>
                                <span>{row.status}</span>
                            </div>
                        ))
                    )}
                </div>
            </div>
        </>
    );
}
