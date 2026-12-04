import { Head, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Banknote,
    CheckCircle2,
    ClipboardCheck,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { ShareDocumentButton } from '@/components/share-document-button';
import { SimplePaymentSheet } from '@/components/simple-payment-sheet';
import type { SimplePaymentContext } from '@/components/simple-payment-sheet';
import { SimpleReceiptSheet } from '@/components/simple-receipt-sheet';
import type { SimpleReceipt } from '@/components/simple-receipt-sheet';
import { SimpleReportIssueSheet } from '@/components/simple-report-issue-sheet';
import type { IssueProperty } from '@/components/simple-report-issue-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatDateTime } from '@/lib/format-date';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { usePendingPayments } from '@/lib/offline-payments';
import { store as storeHandover } from '@/routes/tenant/handovers';

type CollectionRow = {
    lease_id: number;
    unit_name: string | null;
    property_name: string | null;
    tenant_name: string;
    tenant_phone: string | null;
    outstanding: string;
    currency: string;
};

type TodayPayment = {
    id: number;
    tenant_name: string | null;
    unit_name: string | null;
    property_name: string | null;
    amount: string;
    currency: string;
    method: string;
    status: string;
    reference: string | null;
    recorded_offline_at: string | null;
    synced_at: string | null;
    share_url: string;
    pdf_url: string;
};

type Handover = {
    id: number;
    date: string | null;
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
    organization: { id: number; name: string; slug: string };
    greeting: string;
    date_label: string;
    currency: string;
    collection: CollectionRow[];
    collection_count: number;
    summary: { cash: string; recorded: string; count: number };
    payments: TodayPayment[];
    handover: Handover | null;
    payment_context: SimplePaymentContext | null;
    receipt: SimpleReceipt | null;
    can_record_payments: boolean;
    can_report_issue: boolean;
    issue_properties: IssueProperty[];
};

export default function SimpleToday({
    greeting,
    date_label,
    currency,
    collection,
    collection_count,
    summary,
    payments,
    handover,
    payment_context,
    receipt,
    can_record_payments,
    can_report_issue,
    issue_properties,
}: Props) {
    const t = useT();
    const { query, setOverlayParam } = useOverlayParam();
    const { auth } = usePage<{ auth: { user: { id: number } } }>().props;
    const { items: queuedPayments } = usePendingPayments();
    const issueOpen = query.get('issue') === '1';

    const today = new Date().toISOString().slice(0, 10);
    const pendingToday = queuedPayments.filter(
        (payment) =>
            payment.created_by === auth.user.id &&
            payment.paid_on === today &&
            payment.failed_at === null,
    );
    const pendingCash = pendingToday
        .filter((payment) => payment.method === 'cash')
        .reduce((total, payment) => total + Number(payment.amount), 0)
        .toFixed(2);
    const pendingRecorded = pendingToday
        .reduce((total, payment) => total + Number(payment.amount), 0)
        .toFixed(2);
    const displayCash = (Number(summary.cash) + Number(pendingCash)).toFixed(2);
    const displayRecorded = (
        Number(summary.recorded) + Number(pendingRecorded)
    ).toFixed(2);
    const displayCount = summary.count + pendingToday.length;

    const form = useForm({
        counted_total: handover?.counted_total ?? '',
        note: handover?.note ?? '',
    });

    const counted = Number(form.data.counted_total || displayCash);
    const difference = counted - Number(displayCash || 0);
    const differenceLabel =
        Math.abs(difference) < 0.005
            ? t('today.matches_cash')
            : difference > 0
              ? t('today.over', {
                    amount: formatMoney(String(difference), currency),
                })
              : t('today.short', {
                    amount: formatMoney(String(Math.abs(difference)), currency),
                });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            counted_total: counted,
            offline_cash_total: pendingCash,
            offline_recorded_total: pendingRecorded,
            offline_payment_count: pendingToday.length,
            offline_client_uuids: pendingToday.map(
                (payment) => payment.client_uuid,
            ),
        }));
        form.post(storeHandover().url, { preserveScroll: true });
    }

    return (
        <>
            <Head title={t('today.title')} />

            <div className="mx-auto w-full max-w-4xl space-y-4 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            {t('today.hello', { name: greeting })}
                        </p>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {t('today.title')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {date_label}
                        </p>
                    </div>

                    {can_report_issue && issue_properties.length > 0 && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                setOverlayParam('issue', '1', {
                                    only: ['issue_properties'],
                                })
                            }
                        >
                            <AlertTriangle className="size-4" />
                            {t('today.report_issue')}
                        </Button>
                    )}
                </header>

                <div className="grid gap-3 sm:grid-cols-3">
                    <Card>
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">
                                {t('today.to_collect')}
                            </p>
                            <p className="mt-1 text-2xl font-semibold tabular-nums">
                                {collection_count}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t(
                                    'today.units_owing',
                                    { count: collection_count },
                                    collection_count,
                                )}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">
                                {t('today.cash_in_hand')}
                            </p>
                            <p className="mt-1 text-2xl font-semibold tabular-nums">
                                {formatMoney(displayCash, currency)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t(
                                    'today.from_payments',
                                    { count: displayCount },
                                    displayCount,
                                )}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">
                                {t('today.recorded_today')}
                            </p>
                            <p className="mt-1 text-2xl font-semibold tabular-nums">
                                {formatMoney(displayRecorded, currency)}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t('today.cash_and_mpesa')}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('today.units_to_collect')}
                    </h2>
                    {collection.length === 0 ? (
                        <Card>
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                {t('today.everyone_paid')}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                            {collection.map((row) => (
                                <div
                                    key={row.lease_id}
                                    className="flex items-center gap-3 p-3 sm:p-4"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {row.unit_name ?? 'Unit'} ·{' '}
                                            {row.tenant_name}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {row.property_name}
                                            {row.tenant_phone
                                                ? ` · ${row.tenant_phone}`
                                                : ''}
                                        </p>
                                    </div>
                                    <span className="shrink-0 text-sm font-medium tabular-nums">
                                        {formatMoney(
                                            row.outstanding,
                                            row.currency,
                                        )}
                                    </span>
                                    {can_record_payments && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() =>
                                                setOverlayParam(
                                                    'pay',
                                                    String(row.lease_id),
                                                    {
                                                        only: [
                                                            'payment_context',
                                                        ],
                                                    },
                                                )
                                            }
                                        >
                                            <Banknote className="size-4" />
                                            {t('today.record')}
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('today.collected_by_me')}
                    </h2>
                    {payments.length === 0 ? (
                        <Card>
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                {t('today.no_payments')}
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
                                            {` · ${t(`method.${payment.method}`)}`}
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
                                            label={`${t('share.receipt')} · ${payment.tenant_name ?? ''}`}
                                        />
                                        <Badge
                                            variant={
                                                payment.status === 'received'
                                                    ? 'success'
                                                    : payment.status ===
                                                        'refunded'
                                                      ? 'danger'
                                                      : 'warning'
                                            }
                                        >
                                            {t(`status.${payment.status}`)}
                                        </Badge>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        Close the day
                    </h2>
                    <Card>
                        <CardContent className="space-y-4 pt-6">
                            {handover?.acknowledged ? (
                                <>
                                    <div className="flex items-start gap-2 rounded-lg bg-status-success-bg px-3 py-2 text-sm text-status-success-fg">
                                        <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                                        <span>
                                            {t('today.acknowledged')}
                                            {handover.acknowledged_by
                                                ? ` ${t('common.by')} ${handover.acknowledged_by}`
                                                : ''}
                                            .{' '}
                                            {t('today.counted_against', {
                                                counted: formatMoney(
                                                    handover.counted_total,
                                                    currency,
                                                ),
                                                expected: formatMoney(
                                                    handover.expected_total,
                                                    currency,
                                                ),
                                            })}
                                        </span>
                                    </div>
                                    {handover.offline_payment_count > 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'today.pending_included',
                                                {
                                                    amount: formatMoney(
                                                        handover.offline_cash_total,
                                                        currency,
                                                    ),
                                                    count: handover.offline_payment_count,
                                                },
                                                handover.offline_payment_count,
                                            )}
                                        </p>
                                    )}
                                    {handover.note && (
                                        <p className="rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground">
                                            {handover.note}
                                        </p>
                                    )}
                                </>
                            ) : (
                                <form onSubmit={submit} className="space-y-4">
                                    <div className="grid gap-1 rounded-lg bg-muted/50 px-3 py-2 text-sm">
                                        <div className="flex items-center justify-between gap-3">
                                            <span className="text-muted-foreground">
                                                {t(
                                                    'today.cash_recorded_by_you',
                                                )}
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatMoney(
                                                    displayCash,
                                                    currency,
                                                )}
                                            </span>
                                        </div>
                                        <div className="flex items-center justify-between gap-3">
                                            <span className="text-muted-foreground">
                                                {t(
                                                    'today.all_payments_recorded',
                                                )}
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatMoney(
                                                    displayRecorded,
                                                    currency,
                                                )}
                                            </span>
                                        </div>
                                    </div>

                                    {pendingToday.length > 0 && (
                                        <p className="rounded-lg bg-brand-primary-100 px-3 py-2 text-xs text-primary-text">
                                            {t(
                                                'today.pending_included',
                                                {
                                                    amount: formatMoney(
                                                        pendingCash,
                                                        currency,
                                                    ),
                                                    count: pendingToday.length,
                                                },
                                                pendingToday.length,
                                            )}
                                        </p>
                                    )}

                                    <div className="grid gap-2">
                                        <Label htmlFor="counted-cash">
                                            {t('today.cash_you_counted')} (
                                            {currency})
                                        </Label>
                                        <Input
                                            id="counted-cash"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            inputMode="decimal"
                                            placeholder={displayCash}
                                            value={form.data.counted_total}
                                            onChange={(event) =>
                                                form.setData(
                                                    'counted_total',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        {form.errors.counted_total && (
                                            <p className="text-sm text-destructive">
                                                {form.errors.counted_total}
                                            </p>
                                        )}
                                        <p className="text-xs text-muted-foreground">
                                            {differenceLabel}
                                        </p>
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="handover-note">
                                            {t('common.note')}{' '}
                                            <span className="font-normal text-muted-foreground">
                                                ({t('common.optional')})
                                            </span>
                                        </Label>
                                        <textarea
                                            id="handover-note"
                                            value={form.data.note}
                                            onChange={(event) =>
                                                form.setData(
                                                    'note',
                                                    event.target.value,
                                                )
                                            }
                                            rows={2}
                                            placeholder={t(
                                                'today.note_placeholder',
                                            )}
                                            className="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        />
                                        {form.errors.note && (
                                            <p className="text-sm text-destructive">
                                                {form.errors.note}
                                            </p>
                                        )}
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                        className="w-full"
                                    >
                                        <ClipboardCheck className="size-4" />
                                        {form.processing
                                            ? t('today.closing')
                                            : handover
                                              ? t('today.update_button')
                                              : t('today.close_button')}
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </section>
            </div>

            {payment_context && (
                <SimplePaymentSheet
                    context={payment_context}
                    open
                    onClose={() =>
                        setOverlayParam('pay', null, {
                            only: ['payment_context'],
                        })
                    }
                />
            )}

            {receipt && (
                <SimpleReceiptSheet
                    receipt={receipt}
                    open
                    onClose={() =>
                        setOverlayParam('receipt', null, {
                            only: ['receipt'],
                        })
                    }
                />
            )}

            {issueOpen && (
                <SimpleReportIssueSheet
                    open
                    onClose={() =>
                        setOverlayParam('issue', null, {
                            only: ['issue_properties'],
                        })
                    }
                    properties={issue_properties}
                />
            )}
        </>
    );
}
