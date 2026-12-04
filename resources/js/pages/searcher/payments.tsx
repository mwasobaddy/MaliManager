import { Head, Link, router } from '@inertiajs/react';
import { ReceiptText, Smartphone } from 'lucide-react';
import { useState } from 'react';
import { ShareDocumentButton } from '@/components/share-document-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { store as payRent } from '@/routes/searcher/rent-stk';

type PlanInstallment = {
    id: number;
    sequence: number;
    due_on: string | null;
    amount: string;
    paid_amount: string;
    remaining: string;
    status: string;
};

type PaymentPlan = {
    id: number;
    total_amount: string;
    paid_amount: string;
    remaining: string;
    currency: string;
    installments_count: number;
    paid_count: number;
    status: string;
    next_due: string | null;
    next_amount: string | null;
    schedule: PlanInstallment[];
};

type LeaseRow = {
    id: number;
    property_name: string | null;
    unit_name: string | null;
    currency: string;
    outstanding: string;
    due_on: string | null;
    can_stk: boolean;
    payment_plan: PaymentPlan | null;
    payment_details: {
        paybill_number: string | null;
        account_reference: string | null;
        till_number: string | null;
        notes: string | null;
    } | null;
};

type Receipt = {
    id: number;
    amount: string;
    currency: string;
    paid_on: string | null;
    method: string;
    reference: string | null;
    unit_name: string | null;
    property_name: string | null;
    receipt_url: string;
    share_url: string;
    pdf_url: string;
};

type ReceiptPagination = {
    current_page: number;
    last_page: number;
    total: number;
    prev_url: string | null;
    next_url: string | null;
};

type Props = {
    leases: LeaseRow[];
    receipts: Receipt[];
    receipt_pagination: ReceiptPagination | null;
};

export default function SearcherPayments({
    leases,
    receipts,
    receipt_pagination,
}: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('tenant.payments_title')} />

            <div className="space-y-4">
                <header>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {t('tenant.payments_title')}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('tenant.payments_subtitle')}
                    </p>
                </header>

                {leases.length === 0 ? (
                    <Card>
                        <CardContent className="py-12 text-center text-sm text-muted-foreground">
                            {t('tenant.no_active_leases')}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {leases.map((lease) => (
                            <LeasePaymentCard key={lease.id} lease={lease} />
                        ))}
                    </div>
                )}

                <section>
                    <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                        <ReceiptText className="size-4" />
                        {t('tenant.receipts')}
                    </h2>
                    {receipts.length === 0 ? (
                        <Card>
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                {t('tenant.no_receipts')}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                            {receipts.map((receipt) => (
                                <div
                                    key={receipt.id}
                                    className="flex items-center gap-3 p-3 text-sm"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {receipt.unit_name ??
                                                t('tenant.unit')}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {[
                                                receipt.property_name,
                                                receipt.paid_on,
                                                receipt.reference,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    <span className="shrink-0 font-medium tabular-nums">
                                        {formatMoney(
                                            receipt.amount,
                                            receipt.currency,
                                        )}
                                    </span>
                                    <Button asChild size="sm" variant="ghost">
                                        <Link href={receipt.receipt_url}>
                                            {t('tenant.view_receipt')}
                                        </Link>
                                    </Button>
                                    <ShareDocumentButton
                                        url={receipt.share_url}
                                        pdfUrl={receipt.pdf_url}
                                        label={`${t('share.receipt')} · ${receipt.unit_name ?? ''} · ${receipt.paid_on ?? ''}`}
                                    />
                                </div>
                            ))}
                        </div>
                    )}
                    {receipt_pagination && (
                        <div className="mt-3 flex items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                {receipt_pagination.current_page}/
                                {receipt_pagination.last_page} ·{' '}
                                {receipt_pagination.total}
                            </span>
                            <div className="flex gap-2">
                                {receipt_pagination.prev_url ? (
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            href={receipt_pagination.prev_url}
                                        >
                                            {t('home.previous_month')}
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled
                                    >
                                        {t('home.previous_month')}
                                    </Button>
                                )}
                                {receipt_pagination.next_url ? (
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            href={receipt_pagination.next_url}
                                        >
                                            {t('home.next_month')}
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled
                                    >
                                        {t('home.next_month')}
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

function LeasePaymentCard({ lease }: { lease: LeaseRow }) {
    const t = useT();
    const plan = lease.payment_plan;
    const suggested = String(
        Math.ceil(Number(plan?.next_amount ?? lease.outstanding)),
    );
    const [amount, setAmount] = useState(suggested);
    const [submitting, setSubmitting] = useState(false);
    const canPay = lease.can_stk && Number(lease.outstanding) > 0;

    function pay() {
        setSubmitting(true);
        router.post(
            payRent(lease.id).url,
            { amount },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">
                    {lease.unit_name ?? t('tenant.unit')}
                    {lease.property_name ? (
                        <span className="font-normal text-muted-foreground">
                            {' '}
                            · {lease.property_name}
                        </span>
                    ) : null}
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
                <div className="flex items-end justify-between gap-3">
                    <div>
                        <p className="text-muted-foreground">
                            {t('tenant.balance_due')}
                        </p>
                        <p className="text-xl font-semibold tabular-nums">
                            {Number(lease.outstanding) > 0
                                ? formatMoney(lease.outstanding, lease.currency)
                                : t('tenant.paid_up')}
                        </p>
                    </div>
                    {lease.due_on && (
                        <p className="text-xs text-muted-foreground">
                            {t('tenant.due_on', { date: lease.due_on })}
                        </p>
                    )}
                </div>

                {plan && (
                    <div className="space-y-2 rounded-lg border border-border p-3">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-medium">
                                {t('plan.progress', {
                                    paid: plan.paid_count,
                                    count: plan.installments_count,
                                })}
                            </p>
                            {plan.next_due && plan.next_amount && (
                                <p className="text-xs text-muted-foreground">
                                    {t('plan.next', {
                                        amount: formatMoney(
                                            plan.next_amount,
                                            plan.currency,
                                        ),
                                        date: plan.next_due,
                                    })}
                                </p>
                            )}
                        </div>
                        <div className="max-h-44 space-y-1 overflow-y-auto">
                            {plan.schedule.map((item) => (
                                <div
                                    key={item.id}
                                    className="flex items-center justify-between gap-2 text-xs"
                                >
                                    <span className="text-muted-foreground">
                                        {item.sequence}. {item.due_on}
                                    </span>
                                    <span className="tabular-nums">
                                        {formatMoney(
                                            item.amount,
                                            plan.currency,
                                        )}
                                    </span>
                                    <Badge
                                        variant={
                                            item.status === 'paid'
                                                ? 'success'
                                                : item.status === 'partial'
                                                  ? 'warning'
                                                  : 'neutral'
                                        }
                                    >
                                        {t(`plan.status.${item.status}`)}
                                    </Badge>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {canPay && (
                    <div className="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                        <div className="grid gap-1">
                            <Label htmlFor={`pay-amount-${lease.id}`}>
                                {t('plan.pay_amount')}
                            </Label>
                            <div className="flex items-center gap-2">
                                <span className="text-xs font-medium text-muted-foreground">
                                    {lease.currency}
                                </span>
                                <Input
                                    id={`pay-amount-${lease.id}`}
                                    type="number"
                                    min="1"
                                    max={lease.outstanding}
                                    step="1"
                                    inputMode="numeric"
                                    value={amount}
                                    onChange={(event) =>
                                        setAmount(event.target.value)
                                    }
                                />
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {t('plan.amount_hint')}
                            </p>
                        </div>
                        <Button
                            type="button"
                            onClick={pay}
                            disabled={
                                submitting ||
                                Number(amount) <= 0 ||
                                Number(amount) > Number(lease.outstanding)
                            }
                            className="w-full sm:w-auto"
                        >
                            <Smartphone className="size-4" />
                            {submitting
                                ? t('plan.paying')
                                : t('tenant.pay_now')}
                        </Button>
                    </div>
                )}

                {lease.payment_details &&
                    (lease.payment_details.paybill_number ||
                        lease.payment_details.till_number ||
                        lease.payment_details.notes) && (
                        <div className="rounded-lg bg-muted/50 p-3">
                            <p className="mb-1 text-xs font-medium text-muted-foreground uppercase">
                                {t('tenant.how_to_pay')}
                            </p>
                            <div className="space-y-1 text-sm">
                                {lease.payment_details.paybill_number && (
                                    <p>
                                        {t('tenant.paybill')}:{' '}
                                        <span className="font-medium tabular-nums">
                                            {
                                                lease.payment_details
                                                    .paybill_number
                                            }
                                        </span>
                                        {lease.payment_details
                                            .account_reference && (
                                            <>
                                                {' '}
                                                · {t('tenant.account')}{' '}
                                                <span className="font-medium">
                                                    {
                                                        lease.payment_details
                                                            .account_reference
                                                    }
                                                </span>
                                            </>
                                        )}
                                    </p>
                                )}
                                {lease.payment_details.till_number && (
                                    <p>
                                        {t('tenant.till')}:{' '}
                                        <span className="font-medium tabular-nums">
                                            {lease.payment_details.till_number}
                                        </span>
                                    </p>
                                )}
                                {lease.payment_details.notes && (
                                    <p className="text-muted-foreground">
                                        {lease.payment_details.notes}
                                    </p>
                                )}
                            </div>
                        </div>
                    )}
            </CardContent>
        </Card>
    );
}
