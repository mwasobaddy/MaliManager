import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Banknote,
    Building2,
    FileText,
    Settings2,
} from 'lucide-react';
import { ShareDocumentButton } from '@/components/share-document-button';
import { SimpleAllocatePaymentSheet } from '@/components/simple-allocate-payment-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatDateTime } from '@/lib/format-date';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { acknowledge as acknowledgeHandover } from '@/routes/tenant/handovers';
import { index as ownerStatementsIndex } from '@/routes/tenant/owner-statements';
import { index as statementsIndex } from '@/routes/tenant/statements';

type PaymentRow = {
    id: number;
    tenant_name: string | null;
    unit_name: string | null;
    property_name: string | null;
    amount: string;
    currency: string;
    paid_on: string | null;
    method: string;
    status: string;
    reference: string | null;
    recorded_offline_at?: string | null;
    synced_at?: string | null;
    share_url: string;
    pdf_url: string;
    revoke_url: string;
};

type UnmatchedRow = {
    id: number;
    amount: string;
    currency: string;
    reference: string | null;
    paid_on: string | null;
};

type HandoverRow = {
    id: number;
    date: string | null;
    caretaker: string | null;
    expected_total: string;
    recorded_total: string;
    offline_cash_total: string;
    offline_recorded_total: string;
    offline_payment_count: number;
    counted_total: string;
    discrepancy: string;
    payment_count: number;
    note: string | null;
    acknowledged: boolean;
    acknowledged_by: string | null;
};

type Props = {
    currency: string;
    month_label: string;
    summary: { collected: string; count: number };
    unmatched: { count: number; total: string; rows: UnmatchedRow[] };
    handovers: HandoverRow[];
    can_acknowledge_handovers: boolean;
    payments: PaymentRow[];
    payment_details: {
        paybill_number: string | null;
        account_reference: string | null;
        till_number: string | null;
        notes: string | null;
    };
    stk_available: boolean;
    can_setup: boolean;
};

const STATUS: Record<string, 'success' | 'warning' | 'danger'> = {
    received: 'success',
    pending: 'warning',
    refunded: 'danger',
};

export default function SimpleMoney({
    currency,
    month_label,
    summary,
    unmatched,
    handovers,
    can_acknowledge_handovers,
    payments,
    payment_details,
    stk_available,
    can_setup,
}: Props) {
    const t = useT();
    const { query, setOverlayParam } = useOverlayParam();
    const allocateId = Number(query.get('allocate') ?? 0);
    const allocating = unmatched.rows.find((row) => row.id === allocateId);

    const hasDetails =
        payment_details.paybill_number ||
        payment_details.till_number ||
        payment_details.notes;

    return (
        <>
            <Head title={t('money.title')} />

            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {t('money.title')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('money.subtitle', { month: month_label })}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={statementsIndex()}>
                                <FileText className="size-4" />
                                {t('statement.title')}
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={ownerStatementsIndex()}>
                                <Building2 className="size-4" />
                                {t('owner.open')}
                            </Link>
                        </Button>
                        {can_setup && (
                            <Button asChild variant="outline">
                                <Link href="/payments/setup">
                                    <Settings2 className="size-4" />
                                    {t('money.payment_setup')}
                                </Link>
                            </Button>
                        )}
                    </div>
                </header>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Card>
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">
                                {t('money.collected_this_month')}
                            </p>
                            <p className="mt-1 text-2xl font-semibold tabular-nums">
                                {formatMoney(summary.collected, currency)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {summary.count}{' '}
                                {summary.count === 1
                                    ? t('common.payment_one')
                                    : t('common.payment_many')}
                            </p>
                        </CardContent>
                    </Card>
                    <Card
                        className={
                            unmatched.count > 0
                                ? 'border-status-warning-bg'
                                : undefined
                        }
                    >
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">
                                {t('money.unmatched_mpesa')}
                            </p>
                            <p className="mt-1 text-2xl font-semibold tabular-nums">
                                {unmatched.count}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t('money.waiting_for_tenant', {
                                    amount: formatMoney(
                                        unmatched.total,
                                        currency,
                                    ),
                                })}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {!hasDetails && can_setup && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-muted/40 p-4 text-sm">
                        <div className="flex items-start gap-2">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-status-warning-fg" />
                            <p>{t('money.setup_warning')}</p>
                        </div>
                        <Button asChild size="sm">
                            <Link href="/payments/setup">Set up payments</Link>
                        </Button>
                    </div>
                )}

                {!stk_available && (
                    <p className="text-xs text-muted-foreground">
                        {t('money.stk_off')}
                    </p>
                )}

                {unmatched.count > 0 && (
                    <Card className="border-status-warning-bg">
                        <CardContent className="space-y-2 pt-6">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                <Banknote className="size-4" />
                                {t('money.needs_tenant')}
                            </div>
                            {unmatched.rows.map((row) => (
                                <div
                                    key={row.id}
                                    className="flex items-center justify-between gap-3 rounded-lg bg-muted/50 px-3 py-2 text-sm"
                                >
                                    <span className="min-w-0 flex-1 truncate text-muted-foreground">
                                        {row.reference ?? 'M-Pesa receipt'} ·{' '}
                                        {row.paid_on ?? '—'}
                                    </span>
                                    <span className="shrink-0 font-medium tabular-nums">
                                        {formatMoney(row.amount, row.currency)}
                                    </span>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="shrink-0"
                                        onClick={() =>
                                            setOverlayParam(
                                                'allocate',
                                                String(row.id),
                                                { only: ['unmatched'] },
                                            )
                                        }
                                    >
                                        {t('money.allocate')}
                                    </Button>
                                </div>
                            ))}
                            <p className="text-xs text-muted-foreground">
                                {t('money.allocate_hint')}
                            </p>
                        </CardContent>
                    </Card>
                )}

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('money.daily_handovers')}
                    </h2>
                    {handovers.length === 0 ? (
                        <Card>
                            <CardContent className="py-8 text-center text-sm text-muted-foreground">
                                {t('money.no_handovers')}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                            {handovers.map((handover) => {
                                const difference = Number(handover.discrepancy);

                                return (
                                    <div
                                        key={handover.id}
                                        className="grid gap-2 p-3 sm:flex sm:items-center sm:gap-3 sm:p-4"
                                    >
                                        <div className="min-w-0 sm:flex-1">
                                            <p className="truncate font-medium">
                                                {handover.caretaker ??
                                                    t('money.caretaker')}{' '}
                                                · {handover.date}
                                            </p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {t('money.handover_line', {
                                                    count: handover.payment_count,
                                                    expected: formatMoney(
                                                        handover.expected_total,
                                                        currency,
                                                    ),
                                                    counted: formatMoney(
                                                        handover.counted_total,
                                                        currency,
                                                    ),
                                                    gap:
                                                        Math.abs(difference) <
                                                        0.005
                                                            ? t('money.matches')
                                                            : difference > 0
                                                              ? t(
                                                                    'money.over',
                                                                    {
                                                                        amount: formatMoney(
                                                                            String(
                                                                                difference,
                                                                            ),
                                                                            currency,
                                                                        ),
                                                                    },
                                                                )
                                                              : t(
                                                                    'money.short',
                                                                    {
                                                                        amount: formatMoney(
                                                                            String(
                                                                                Math.abs(
                                                                                    difference,
                                                                                ),
                                                                            ),
                                                                            currency,
                                                                        ),
                                                                    },
                                                                ),
                                                })}
                                            </p>
                                            {handover.offline_payment_count >
                                                0 && (
                                                <p className="truncate text-xs text-status-warning-fg">
                                                    {t(
                                                        'money.offline_included',
                                                        {
                                                            amount: formatMoney(
                                                                handover.offline_cash_total,
                                                                currency,
                                                            ),
                                                        },
                                                    )}
                                                </p>
                                            )}
                                            {handover.note && (
                                                <p className="truncate text-xs text-muted-foreground italic">
                                                    {handover.note}
                                                </p>
                                            )}
                                        </div>

                                        <div className="flex items-center justify-between gap-2 sm:justify-end">
                                            {handover.acknowledged ? (
                                                <Badge variant="success">
                                                    {t('money.acknowledged')}
                                                </Badge>
                                            ) : can_acknowledge_handovers ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            acknowledgeHandover(
                                                                handover.id,
                                                            ).url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                                preserveState: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    {t('common.acknowledge')}
                                                </Button>
                                            ) : (
                                                <Badge variant="warning">
                                                    {t('money.waiting')}
                                                </Badge>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('money.recent_payments')}
                    </h2>
                    {payments.length === 0 ? (
                        <Card>
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                {t('money.no_payments')}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                            {payments.map((payment) => (
                                <div
                                    key={payment.id}
                                    className="flex items-center gap-3 p-3 text-sm sm:p-4"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {payment.tenant_name ??
                                                'Unmatched payment'}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {payment.unit_name}
                                            {payment.property_name
                                                ? ` · ${payment.property_name}`
                                                : ''}
                                            {payment.paid_on
                                                ? ` · ${payment.paid_on}`
                                                : ''}
                                            {payment.reference
                                                ? ` · ${payment.reference}`
                                                : ''}
                                            {payment.recorded_offline_at
                                                ? ` · ${t(
                                                      'offline.recorded_label',
                                                      {
                                                          date: formatDateTime(
                                                              payment.synced_at ??
                                                                  payment.recorded_offline_at,
                                                          ),
                                                      },
                                                  )}`
                                                : ''}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-1">
                                        <span className="font-medium tabular-nums">
                                            {formatMoney(
                                                payment.amount,
                                                payment.currency,
                                            )}
                                        </span>
                                        <ShareDocumentButton
                                            url={payment.share_url}
                                            pdfUrl={payment.pdf_url}
                                            revokeUrl={payment.revoke_url}
                                            label={`${t('share.receipt')} · ${payment.tenant_name ?? ''} · ${payment.paid_on ?? ''}`}
                                        />
                                        <Badge
                                            variant={
                                                STATUS[payment.status] ??
                                                'neutral'
                                            }
                                            className="capitalize"
                                        >
                                            {t(`status.${payment.status}`)}
                                        </Badge>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {allocating && (
                <SimpleAllocatePaymentSheet
                    payment={allocating}
                    open
                    onClose={() =>
                        setOverlayParam('allocate', null, {
                            only: ['unmatched'],
                        })
                    }
                />
            )}
        </>
    );
}
