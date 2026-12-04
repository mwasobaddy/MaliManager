import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Paintbrush,
    Send,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { OwnerFeeRulesSheet } from '@/components/owner-fee-rules-sheet';
import { OwnerPayoutSheet } from '@/components/owner-payout-sheet';
import type {
    OwnerPayout,
    PayoutProperty,
} from '@/components/owner-payout-sheet';
import { OwnerRecipientsSheet } from '@/components/owner-recipients-sheet';
import type { OwnerRecipientOptions } from '@/components/owner-recipients-sheet';
import { ShareDocumentButton } from '@/components/share-document-button';
import { StatementLetterheadSheet } from '@/components/statement-letterhead-sheet';
import type { BrandingOptions } from '@/components/statement-letterhead-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatDateTime } from '@/lib/format-date';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import {
    index as ownerStatementsIndex,
    send as sendOwnerStatements,
    settings as ownerStatementSettings,
} from '@/routes/tenant/owner-statements';
import { catchupPreview } from '@/routes/tenant/owner-statements';
import {
    send as sendCombinedStatement,
    settings as combinedStatementSettings,
} from '@/routes/tenant/owner-statements/combined';
import { retry as retryOwnerStatement } from '@/routes/tenant/owner-statements/deliveries';
import { reconciliation as payoutReconciliation } from '@/routes/tenant/owner-statements/payouts';
import { resend as resendOwnerRun } from '@/routes/tenant/owner-statements/runs';
import { index as statementsIndex } from '@/routes/tenant/statements';

type Section = {
    currency: string;
    rent_collected: string;
    utility_collected: string;
    fee_collected: string;
    collected: string;
    expenses: string;
    net: string;
    management_fee?: string;
    distribution?: string;
    outstanding: string;
};

type Combined = {
    month_label: string;
    frozen: boolean;
    sections: Section[];
    share_url: string;
    pdf_url: string;
    revoke_url: string;
};

type OwnerStatement = {
    property: {
        id: number;
        name: string;
        address: string | null;
        city: string | null;
    };
    occupancy: { units: number; occupied: number; rate: number };
    sections: Section[];
    frozen: boolean;
    share_url: string;
    pdf_url: string;
    revoke_url: string;
};

type Delivery = {
    id: number;
    property_name: string;
    channel: string | null;
    address: string | null;
    run_id: string | null;
    status: string;
    error: string | null;
    attempts: number;
    sent_at: string | null;
    whatsapp_url: string | null;
};

type DeliveryRun = {
    run_id: string;
    created_at: string | null;
    total: number;
    sent: number;
    failed: number;
    queued: number;
    skipped: number;
    deliveries: Delivery[];
};

type Props = {
    period: { year: number; month: number; label: string };
    statements: OwnerStatement[];
    branding: BrandingOptions;
    can_manage_branding: boolean;
    can_manage_organization_branding: boolean;
    can_send: boolean;
    deliveries: Delivery[];
    delivery_runs: DeliveryRun[];
    settings: { auto_send: boolean; send_day: number };
    combined_settings: { auto_send: boolean; send_day: number };
    recipients: OwnerRecipientOptions;
    can_manage_recipients: boolean;
    can_manage_fee_rules: boolean;
    can_manage_payouts: boolean;
    payouts: OwnerPayout[];
    combined: Combined;
};

export default function SimpleOwnerStatements({
    period,
    statements,
    branding,
    can_manage_branding,
    can_manage_organization_branding,
    can_send,
    delivery_runs,
    settings,
    combined_settings,
    recipients,
    can_manage_recipients,
    can_manage_fee_rules,
    can_manage_payouts,
    payouts,
    combined,
}: Props) {
    const t = useT();
    const { query, setOverlayParam } = useOverlayParam();
    const letterheadOpen = query.get('brand') === '1';
    const recipientsOpen = query.get('recipients') === '1';
    const feeRulesOpen = query.get('fees') === '1';
    const payoutParam = query.get('payout') ?? '';
    const [payoutPropertyId, payoutCurrency] = payoutParam.split(':');
    const payoutOpen = payoutParam !== '';
    const payoutProperties: PayoutProperty[] = statements.map((statement) => ({
        id: statement.property.id,
        name: statement.property.name,
        sections: statement.sections.map((section) => ({
            currency: section.currency,
            distribution: section.distribution ?? '0.00',
            payouts: payouts.filter(
                (payout) =>
                    payout.property_id === statement.property.id &&
                    payout.currency === section.currency,
            ),
        })),
    }));
    const [autoSend, setAutoSend] = useState(settings.auto_send);
    const [sendDay, setSendDay] = useState(String(settings.send_day));
    const [combinedAutoSend, setCombinedAutoSend] = useState(
        combined_settings.auto_send,
    );
    const [combinedSendDay, setCombinedSendDay] = useState(
        String(combined_settings.send_day),
    );

    function sendAll() {
        router.post(
            sendOwnerStatements().url,
            { year: period.year, month: period.month },
            { preserveScroll: true },
        );
    }

    function saveSchedule() {
        router.put(
            ownerStatementSettings().url,
            { auto_send: autoSend, send_day: Number(sendDay) },
            { preserveScroll: true },
        );
    }

    function saveCombinedSchedule() {
        router.put(
            combinedStatementSettings().url,
            {
                auto_send: combinedAutoSend,
                send_day: Number(combinedSendDay),
            },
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

    function moveMonth(offset: number) {
        const date = new Date(period.year, period.month - 1 + offset, 1);
        router.get(
            ownerStatementsIndex().url,
            { year: date.getFullYear(), month: date.getMonth() + 1 },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t('owner.title')} />

            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={statementsIndex()}>
                            <ArrowLeft className="size-4" />
                            {t('statement.title')}
                        </Link>
                    </Button>
                    <div className="mt-2 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {t('owner.title')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('owner.subtitle')}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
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
                            {can_manage_recipients && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        setOverlayParam('recipients', '1', {
                                            replace: true,
                                        })
                                    }
                                >
                                    <Users className="size-4" />
                                    {t('owner.recipients_button')}
                                </Button>
                            )}
                            {can_manage_fee_rules && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        setOverlayParam('fees', '1', {
                                            replace: true,
                                        })
                                    }
                                >
                                    {t('owner.fee_rules_button')}
                                </Button>
                            )}
                            {can_send && (
                                <Button asChild variant="outline">
                                    <Link href={catchupPreview().url}>
                                        {t('owner.catchup_button')}
                                    </Link>
                                </Button>
                            )}
                            {can_manage_payouts && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={
                                            payoutReconciliation({
                                                query: {
                                                    year: period.year,
                                                    month: period.month,
                                                },
                                            }).url
                                        }
                                    >
                                        {t('owner.reconciliation_button')}
                                    </Link>
                                </Button>
                            )}
                            {can_send && statements.length > 0 && (
                                <Button type="button" onClick={sendAll}>
                                    <Send className="size-4" />
                                    {t('owner.send_all')}
                                </Button>
                            )}
                            {can_send && combined.sections.length > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            sendCombinedStatement().url,
                                            {
                                                year: period.year,
                                                month: period.month,
                                            },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Send className="size-4" />
                                    {t('owner.send_combined')}
                                </Button>
                            )}
                        </div>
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

                {combined.sections.length > 0 && (
                    <Card>
                        <CardContent className="space-y-4 pt-6">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <h2 className="text-sm font-semibold">
                                        {t('owner.combined')}
                                    </h2>
                                    <p className="text-xs text-muted-foreground">
                                        {combined.month_label}
                                        {combined.frozen
                                            ? ` · ${t('statement.frozen')}`
                                            : ''}
                                    </p>
                                </div>
                                <ShareDocumentButton
                                    url={combined.share_url}
                                    pdfUrl={combined.pdf_url}
                                    revokeUrl={combined.revoke_url}
                                    label={`${t('owner.combined')} · ${combined.month_label}`}
                                />
                            </div>

                            {combined.sections.map((section) => (
                                <div
                                    key={section.currency}
                                    className="grid gap-3 sm:grid-cols-5"
                                >
                                    <div className="rounded-lg bg-muted/50 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            {t('owner.collected')}
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {formatMoney(
                                                section.collected,
                                                section.currency,
                                            )}
                                        </p>
                                    </div>
                                    <div className="rounded-lg bg-muted/50 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            {t('owner.expenses')}
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {formatMoney(
                                                section.expenses,
                                                section.currency,
                                            )}
                                        </p>
                                    </div>
                                    <div className="rounded-lg bg-muted/50 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            {t('owner.management_fee_amount')}
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {formatMoney(
                                                section.management_fee ??
                                                    '0.00',
                                                section.currency,
                                            )}
                                        </p>
                                    </div>
                                    <div className="rounded-lg bg-muted/50 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            {t('owner.distribution')}
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {formatMoney(
                                                section.distribution ?? '0.00',
                                                section.currency,
                                            )}
                                        </p>
                                    </div>
                                    <div className="rounded-lg bg-muted/50 p-3">
                                        <p className="text-xs text-muted-foreground">
                                            {t('owner.outstanding')}
                                        </p>
                                        <p className="mt-1 font-semibold tabular-nums">
                                            {formatMoney(
                                                section.outstanding,
                                                section.currency,
                                            )}
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                {statements.length === 0 ? (
                    <Card>
                        <CardContent className="py-12 text-center text-sm text-muted-foreground">
                            {t('owner.no_statements')}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {statements.map((statement) => (
                            <Card key={statement.property.id}>
                                <CardContent className="space-y-4 pt-6">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold">
                                                {statement.property.name}
                                            </p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {[
                                                    statement.property.address,
                                                    statement.property.city,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ') || '—'}
                                            </p>
                                        </div>
                                        <ShareDocumentButton
                                            url={statement.share_url}
                                            pdfUrl={statement.pdf_url}
                                            revokeUrl={statement.revoke_url}
                                            label={`${t('owner.title')} · ${statement.property.name} · ${period.label}`}
                                        />
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        <Badge variant="neutral">
                                            {t('owner.occupancy')}
                                        </Badge>
                                        {statement.frozen && (
                                            <Badge variant="neutral">
                                                {t('statement.frozen')}
                                            </Badge>
                                        )}
                                        {t('owner.occupied', {
                                            occupied:
                                                statement.occupancy.occupied,
                                            units: statement.occupancy.units,
                                        })}
                                    </div>

                                    {statement.sections.map((section) => (
                                        <div
                                            key={section.currency}
                                            className="grid gap-3 sm:grid-cols-6"
                                        >
                                            <div className="rounded-lg bg-muted/50 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    {t('owner.collected')}
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {formatMoney(
                                                        section.collected,
                                                        section.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-lg bg-muted/50 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    {t('owner.expenses')}
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {formatMoney(
                                                        section.expenses,
                                                        section.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-lg bg-muted/50 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    {t('owner.net')}
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {formatMoney(
                                                        section.net,
                                                        section.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-lg bg-muted/50 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        'owner.management_fee_amount',
                                                    )}
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {formatMoney(
                                                        section.management_fee ??
                                                            '0.00',
                                                        section.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-lg bg-muted/50 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    {t('owner.distribution')}
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {formatMoney(
                                                        section.distribution ??
                                                            '0.00',
                                                        section.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-lg bg-muted/50 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    {t('owner.outstanding')}
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {formatMoney(
                                                        section.outstanding,
                                                        section.currency,
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                    ))}

                                    {statement.sections.map((section) => {
                                        const sectionPayouts = payouts.filter(
                                            (item) =>
                                                item.property_id ===
                                                    statement.property.id &&
                                                item.currency ===
                                                    section.currency,
                                        );
                                        const paid = sectionPayouts
                                            .filter(
                                                (item) =>
                                                    item.status === 'paid',
                                            )
                                            .reduce(
                                                (total, item) =>
                                                    total + Number(item.amount),
                                                0,
                                            );
                                        const pending = sectionPayouts
                                            .filter(
                                                (item) =>
                                                    item.status === 'pending',
                                            )
                                            .reduce(
                                                (total, item) =>
                                                    total + Number(item.amount),
                                                0,
                                            );

                                        return (
                                            <div
                                                key={`payout-${section.currency}`}
                                                className="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3 text-xs"
                                            >
                                                <div className="text-muted-foreground">
                                                    <p>
                                                        {t(
                                                            'owner.distribution',
                                                        )}
                                                        :{' '}
                                                        {formatMoney(
                                                            section.distribution ??
                                                                '0.00',
                                                            section.currency,
                                                        )}
                                                    </p>
                                                    {(paid > 0 ||
                                                        pending > 0) && (
                                                        <p>
                                                            {paid > 0 &&
                                                                `${t('owner.payout_paid')} ${formatMoney(paid.toFixed(2), section.currency)}`}
                                                            {paid > 0 &&
                                                                pending > 0 &&
                                                                ' · '}
                                                            {pending > 0 &&
                                                                `${t('owner.payout_pending')} ${formatMoney(pending.toFixed(2), section.currency)}`}
                                                        </p>
                                                    )}
                                                </div>
                                                {can_manage_payouts && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setOverlayParam(
                                                                'payout',
                                                                `${statement.property.id}:${section.currency}`,
                                                                {
                                                                    replace: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        {t(
                                                            'owner.payout_button',
                                                        )}
                                                    </Button>
                                                )}
                                            </div>
                                        );
                                    })}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                {can_send && (
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            <h2 className="text-sm font-semibold">
                                {t('owner.schedule')}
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
                                {t('owner.auto_send')}
                            </label>
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="grid gap-1">
                                    <span className="text-xs text-muted-foreground">
                                        {t('owner.send_day')}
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
                                    {t('owner.save_schedule')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {can_send && (
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            <h2 className="text-sm font-semibold">
                                {t('owner.combined_schedule')}
                            </h2>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={combinedAutoSend}
                                    onChange={(event) =>
                                        setCombinedAutoSend(
                                            event.target.checked,
                                        )
                                    }
                                    className="size-4 accent-primary"
                                />
                                {t('owner.combined_auto_send')}
                            </label>
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="grid gap-1">
                                    <span className="text-xs text-muted-foreground">
                                        {t('owner.combined_send_day')}
                                    </span>
                                    <select
                                        value={combinedSendDay}
                                        onChange={(event) =>
                                            setCombinedSendDay(
                                                event.target.value,
                                            )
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
                                    onClick={saveCombinedSchedule}
                                >
                                    {t('owner.combined_save_schedule')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('owner.delivery_log')}
                    </h2>
                    {delivery_runs.length === 0 ? (
                        <Card>
                            <CardContent className="py-8 text-center text-sm text-muted-foreground">
                                {t('owner.no_deliveries')}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="space-y-3">
                            {delivery_runs.map((run) => (
                                <div
                                    key={run.run_id}
                                    className="overflow-hidden rounded-xl border border-border bg-card"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2 bg-muted/40 px-3 py-2">
                                        <div>
                                            <p className="text-sm font-medium">
                                                #{run.run_id.slice(-6)}
                                                {run.created_at
                                                    ? ` · ${formatDateTime(run.created_at)}`
                                                    : ''}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {run.total} · {run.sent}{' '}
                                                {t(
                                                    'statement.delivery_status.sent',
                                                ).toLowerCase()}
                                                {run.failed > 0
                                                    ? ` · ${run.failed} ${t('statement.delivery_status.failed').toLowerCase()}`
                                                    : ''}
                                                {run.queued > 0
                                                    ? ` · ${run.queued} ${t('statement.delivery_status.queued').toLowerCase()}`
                                                    : ''}
                                                {run.skipped > 0
                                                    ? ` · ${run.skipped} ${t('statement.delivery_status.skipped').toLowerCase()}`
                                                    : ''}
                                            </p>
                                        </div>
                                        {run.failed + run.skipped > 0 && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(
                                                        resendOwnerRun(
                                                            run.run_id,
                                                        ).url,
                                                        {
                                                            year: period.year,
                                                            month: period.month,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {t('owner.resend_failed')}
                                            </Button>
                                        )}
                                    </div>

                                    <div className="divide-y divide-border">
                                        {run.deliveries.map((delivery) => (
                                            <div
                                                key={delivery.id}
                                                className="flex items-center gap-3 p-3 text-sm"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate font-medium">
                                                        {delivery.property_name}
                                                    </p>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {delivery.channel
                                                            ? `${t('owner.channel')}: ${delivery.channel} · `
                                                            : ''}
                                                        {delivery.address ??
                                                            '—'}{' '}
                                                        ·{' '}
                                                        {t(
                                                            'statement.attempts',
                                                        )}
                                                        : {delivery.attempts}
                                                        {delivery.sent_at
                                                            ? ` · ${formatDateTime(delivery.sent_at)}`
                                                            : ''}
                                                    </p>
                                                    {delivery.error && (
                                                        <p className="truncate text-xs text-status-danger-fg">
                                                            {delivery.error}
                                                        </p>
                                                    )}
                                                    {delivery.whatsapp_url && (
                                                        <a
                                                            href={
                                                                delivery.whatsapp_url
                                                            }
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="text-xs font-medium text-status-success-fg underline"
                                                        >
                                                            {t(
                                                                'owner.whatsapp',
                                                            )}
                                                        </a>
                                                    )}
                                                </div>
                                                <Badge
                                                    variant={statusVariant(
                                                        delivery.status,
                                                    )}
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
                                                                retryOwnerStatement(
                                                                    delivery.id,
                                                                ).url,
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        {t('statement.retry')}
                                                    </Button>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {can_manage_payouts && payoutProperties.length > 0 && (
                <OwnerPayoutSheet
                    open={payoutOpen}
                    onClose={() =>
                        setOverlayParam('payout', null, { replace: true })
                    }
                    period={period}
                    properties={payoutProperties}
                    initial={
                        payoutOpen
                            ? {
                                  propertyId: Number(payoutPropertyId),
                                  currency: payoutCurrency,
                              }
                            : null
                    }
                />
            )}

            {can_manage_fee_rules && (
                <OwnerFeeRulesSheet
                    open={feeRulesOpen}
                    onClose={() =>
                        setOverlayParam('fees', null, { replace: true })
                    }
                    options={recipients}
                />
            )}

            {can_manage_recipients && (
                <OwnerRecipientsSheet
                    open={recipientsOpen}
                    onClose={() =>
                        setOverlayParam('recipients', null, {
                            replace: true,
                        })
                    }
                    options={recipients}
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
