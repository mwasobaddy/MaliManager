import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Send } from 'lucide-react';
import { ShareDocumentButton } from '@/components/share-document-button';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { index as paymentsIndex } from '@/routes/tenant/payments';
import {
    index as statementsIndex,
    send as sendStatements,
} from '@/routes/tenant/statements';

type Plan = {
    paid_count: number;
    installments_count: number;
    next_due: string | null;
    next_amount: string | null;
};

type Statement = {
    lease_id: number;
    tenant_name: string;
    property_name: string | null;
    unit_name: string | null;
    charges_total: string;
    paid_total: string;
    balance_now: string;
    credit: string;
    currency: string;
    plan: Plan | null;
    share_url: string;
    pdf_url: string;
    revoke_url: string;
};

type Props = {
    period: { year: number; month: number; label: string };
    statements: Statement[];
    totals: { charges: string; paid: string; count: number };
    currency: string;
    can_send: boolean;
};

export default function SimpleStatements({
    period,
    statements,
    totals,
    currency,
    can_send,
}: Props) {
    const t = useT();

    function moveMonth(offset: number) {
        const date = new Date(period.year, period.month - 1 + offset, 1);
        router.get(
            statementsIndex().url,
            { year: date.getFullYear(), month: date.getMonth() + 1 },
            { preserveState: true, preserveScroll: true },
        );
    }

    function sendAll() {
        router.post(
            sendStatements().url,
            { year: period.year, month: period.month },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t('statement.title')} />

            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={paymentsIndex()}>
                            <ArrowLeft className="size-4" />
                            {t('nav.money')}
                        </Link>
                    </Button>
                    <div className="mt-2 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {t('statement.title')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('statement.subtitle')}
                            </p>
                        </div>
                        {can_send && statements.length > 0 && (
                            <Button type="button" onClick={sendAll}>
                                <Send className="size-4" />
                                {t('statement.send_all')}
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label={t('home.previous_month')}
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
                        aria-label={t('home.next_month')}
                        onClick={() => moveMonth(1)}
                    >
                        <ChevronRight className="size-4" />
                    </Button>
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    <Card>
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">
                                {t('statement.charges')}
                            </p>
                            <p className="mt-1 text-xl font-semibold tabular-nums">
                                {formatMoney(totals.charges, currency)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">
                                {t('statement.paid')}
                            </p>
                            <p className="mt-1 text-xl font-semibold tabular-nums">
                                {formatMoney(totals.paid, currency)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">
                                {t('tenant.title')}
                            </p>
                            <p className="mt-1 text-xl font-semibold tabular-nums">
                                {totals.count}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {statements.length === 0 ? (
                    <Card>
                        <CardContent className="py-12 text-center text-sm text-muted-foreground">
                            {t('statement.no_statements')}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                        {statements.map((statement) => (
                            <div
                                key={statement.lease_id}
                                className="grid gap-2 p-3 sm:flex sm:items-center sm:gap-3 sm:p-4"
                            >
                                <div className="min-w-0 sm:flex-1">
                                    <p className="truncate font-medium">
                                        {statement.unit_name ?? 'Unit'} ·{' '}
                                        {statement.tenant_name}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {statement.property_name}
                                        {statement.plan
                                            ? ` · ${t('statement.plan')} ${statement.plan.paid_count}/${statement.plan.installments_count}`
                                            : ''}
                                    </p>
                                </div>

                                <div className="flex items-center justify-between gap-3 sm:shrink-0 sm:justify-end">
                                    <div className="text-right text-xs">
                                        <p className="text-muted-foreground">
                                            {t('statement.charges')}{' '}
                                            {formatMoney(
                                                statement.charges_total,
                                                statement.currency,
                                            )}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {t('statement.paid')}{' '}
                                            {formatMoney(
                                                statement.paid_total,
                                                statement.currency,
                                            )}
                                        </p>
                                    </div>
                                    <span className="shrink-0 text-right font-semibold tabular-nums">
                                        {formatMoney(
                                            statement.balance_now,
                                            statement.currency,
                                        )}
                                        {Number(statement.credit) > 0 && (
                                            <span className="block text-[10px] font-normal text-status-success-fg">
                                                Credit{' '}
                                                {formatMoney(
                                                    statement.credit,
                                                    statement.currency,
                                                )}
                                            </span>
                                        )}
                                    </span>
                                    <ShareDocumentButton
                                        url={statement.share_url}
                                        pdfUrl={statement.pdf_url}
                                        revokeUrl={statement.revoke_url}
                                        label={`${t('statement.title')} · ${statement.tenant_name} · ${period.label}`}
                                    />
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
