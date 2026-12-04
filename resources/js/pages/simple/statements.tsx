import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Lock,
    Paintbrush,
    Send,
    Unlock,
} from 'lucide-react';
import { useState } from 'react';
import { ShareDocumentButton } from '@/components/share-document-button';
import { StatementLetterheadSheet } from '@/components/statement-letterhead-sheet';
import type { BrandingOptions } from '@/components/statement-letterhead-sheet';
import { StatementPeriodRangeSheet } from '@/components/statement-period-range-sheet';
import { StatementPeriodSheet } from '@/components/statement-period-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatDate } from '@/lib/format-date';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { index as ownerStatementsIndex } from '@/routes/tenant/owner-statements';
import { index as paymentsIndex } from '@/routes/tenant/payments';
import {
    index as statementsIndex,
    send as sendStatements,
    settings as statementSettings,
} from '@/routes/tenant/statements';
import { retry as retryStatement } from '@/routes/tenant/statements/deliveries';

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
    closing_balance: string;
    closing_credit: string;
    currency: string;
    plan: Plan | null;
    share_url: string;
    pdf_url: string;
    revoke_url: string;
};

type Delivery = {
    id: number;
    tenant_name: string;
    unit_name: string | null;
    status: string;
    channel: string | null;
    error: string | null;
    attempts: number;
    sent_at: string | null;
};

type Props = {
    period: { year: number; month: number; label: string };
    statements: Statement[];
    totals: { charges: string; paid: string; count: number };
    currency: string;
    can_send: boolean;
    deliveries: Delivery[];
    settings: { auto_send: boolean; send_day: number };
    branding: BrandingOptions;
    can_manage_branding: boolean;
    can_manage_organization_branding: boolean;
    period_meta: {
        status: 'open' | 'closed';
        closed_at: string | null;
        closed_by: string | null;
        can_close: boolean;
        can_reopen: boolean;
        can_bulk_close: boolean;
    };
};

export default function SimpleStatements({
    period,
    statements,
    totals,
    currency,
    can_send,
    deliveries,
    settings,
    branding,
    can_manage_branding,
    can_manage_organization_branding,
    period_meta,
}: Props) {
    const t = useT();
    const { query, setOverlayParam } = useOverlayParam();
    const letterheadOpen = query.get('brand') === '1';
    const periodParam = query.get('period');
    const periodSheetMode =
        periodParam === 'close' || periodParam === 'reopen'
            ? periodParam
            : null;
    const rangeSheetOpen = periodParam === 'range';
    const closePreview = {
        tenants: statements.length,
        charges: totals.charges,
        paid: totals.paid,
        arrears: statements
            .reduce(
                (total, statement) => total + Number(statement.closing_balance),
                0,
            )
            .toFixed(2),
    };
    const [autoSend, setAutoSend] = useState(settings.auto_send);
    const [sendDay, setSendDay] = useState(String(settings.send_day));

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

    function saveSchedule() {
        router.put(
            statementSettings().url,
            { auto_send: autoSend, send_day: Number(sendDay) },
            { preserveScroll: true },
        );
    }

    function statusVariant(status: string) {
        return status === 'sent'
            ? 'success'
            : status === 'failed'
              ? 'danger'
              : status === 'skipped'
                ? 'neutral'
                : 'warning';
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
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={ownerStatementsIndex()}>
                                    {t('owner.open')}
                                </Link>
                            </Button>
                            {can_manage_branding && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        setOverlayParam('brand', '1', {
                                            replace: true,
                                        })
                                    }
                                >
                                    <Paintbrush className="size-4" />
                                    {t('branding.button')}
                                </Button>
                            )}
                            {can_send && statements.length > 0 && (
                                <Button type="button" onClick={sendAll}>
                                    <Send className="size-4" />
                                    {t('statement.send_all')}
                                </Button>
                            )}
                        </div>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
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

                    {period_meta.status === 'closed' && (
                        <Badge variant="neutral">
                            <Lock className="size-3" />
                            {t('statement.month_closed')}
                        </Badge>
                    )}

                    <div className="ml-auto flex flex-wrap gap-2">
                        {period_meta.can_close && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    setOverlayParam('period', 'close', {
                                        replace: true,
                                    })
                                }
                            >
                                <Lock className="size-4" />
                                {t('statement.close_month')}
                            </Button>
                        )}
                        {period_meta.can_bulk_close && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    setOverlayParam('period', 'range', {
                                        replace: true,
                                    })
                                }
                            >
                                {t('statement.bulk_close')}
                            </Button>
                        )}
                        {period_meta.can_reopen && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    setOverlayParam('period', 'reopen', {
                                        replace: true,
                                    })
                                }
                            >
                                <Unlock className="size-4" />
                                {t('statement.reopen_month')}
                            </Button>
                        )}
                    </div>
                </div>

                {period_meta.status === 'closed' && (
                    <p className="text-xs text-muted-foreground">
                        {t('statement.period_closed_note')}
                        {period_meta.closed_at
                            ? ` ${t('statement.closed_on', {
                                  date: formatDate(period_meta.closed_at),
                              })}`
                            : ''}
                    </p>
                )}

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
                                        <span className="block text-[10px] font-normal text-muted-foreground">
                                            {t('statement.closing')}
                                        </span>
                                        {formatMoney(
                                            statement.closing_balance,
                                            statement.currency,
                                        )}
                                        {Number(statement.closing_credit) >
                                            0 && (
                                            <span className="block text-[10px] font-normal text-status-success-fg">
                                                Credit{' '}
                                                {formatMoney(
                                                    statement.closing_credit,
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

                {can_send && (
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            <h2 className="text-sm font-semibold">
                                {t('statement.schedule')}
                            </h2>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={autoSend}
                                    onChange={(event) =>
                                        setAutoSend(event.target.checked)
                                    }
                                    className="size-4 accent-primary"
                                />
                                {t('statement.auto_send')}
                            </label>
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="grid gap-1">
                                    <span className="text-xs text-muted-foreground">
                                        {t('statement.send_day')}
                                    </span>
                                    <select
                                        value={sendDay}
                                        onChange={(event) =>
                                            setSendDay(event.target.value)
                                        }
                                        className="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                                    >
                                        {Array.from(
                                            { length: 28 },
                                            (_, index) => index + 1,
                                        ).map((day) => (
                                            <option key={day} value={day}>
                                                {day}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={saveSchedule}
                                >
                                    {t('statement.save_schedule')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('statement.delivery_log')}
                    </h2>
                    {deliveries.length === 0 ? (
                        <Card>
                            <CardContent className="py-8 text-center text-sm text-muted-foreground">
                                {t('statement.no_deliveries')}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                            {deliveries.map((delivery) => (
                                <div
                                    key={delivery.id}
                                    className="flex items-center gap-3 p-3 text-sm"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {delivery.unit_name ?? 'Unit'} ·{' '}
                                            {delivery.tenant_name}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {delivery.channel
                                                ? `${t('statement.channel')}: ${delivery.channel} · `
                                                : ''}
                                            {t('statement.attempts')}:{' '}
                                            {delivery.attempts}
                                            {delivery.sent_at
                                                ? ` · ${delivery.sent_at}`
                                                : ''}
                                        </p>
                                        {delivery.error && (
                                            <p className="truncate text-xs text-status-danger-fg">
                                                {delivery.error}
                                            </p>
                                        )}
                                    </div>
                                    <Badge
                                        variant={statusVariant(delivery.status)}
                                    >
                                        {t(
                                            `statement.delivery_status.${delivery.status}`,
                                        )}
                                    </Badge>
                                    {delivery.status !== 'sent' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    retryStatement(delivery.id)
                                                        .url,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t('statement.retry')}
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {rangeSheetOpen && (
                <StatementPeriodRangeSheet
                    open
                    period={period}
                    onClose={() =>
                        setOverlayParam('period', null, { replace: true })
                    }
                />
            )}

            {periodSheetMode && (
                <StatementPeriodSheet
                    open
                    mode={periodSheetMode}
                    period={period}
                    preview={closePreview}
                    currency={currency}
                    onClose={() =>
                        setOverlayParam('period', null, { replace: true })
                    }
                />
            )}

            {can_manage_branding && (
                <StatementLetterheadSheet
                    open={letterheadOpen}
                    onClose={() =>
                        setOverlayParam('brand', null, { replace: true })
                    }
                    branding={branding}
                    canManageOrganization={can_manage_organization_branding}
                />
            )}
        </>
    );
}
