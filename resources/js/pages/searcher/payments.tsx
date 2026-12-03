import { Head, Link, router } from '@inertiajs/react';
import { ReceiptText, Smartphone } from 'lucide-react';
import { ShareDocumentButton } from '@/components/share-document-button';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { store as payRent } from '@/routes/searcher/rent-stk';

type LeaseRow = {
    id: number;
    property_name: string | null;
    unit_name: string | null;
    currency: string;
    outstanding: string;
    due_on: string | null;
    can_stk: boolean;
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
};

type Props = {
    leases: LeaseRow[];
    receipts: Receipt[];
};

export default function SearcherPayments({ leases, receipts }: Props) {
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
                            <Card key={lease.id}>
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
                                                    ? formatMoney(
                                                          lease.outstanding,
                                                          lease.currency,
                                                      )
                                                    : t('tenant.paid_up')}
                                            </p>
                                        </div>
                                        {lease.due_on && (
                                            <p className="text-xs text-muted-foreground">
                                                {t('tenant.due_on', {
                                                    date: lease.due_on,
                                                })}
                                            </p>
                                        )}
                                    </div>

                                    {lease.can_stk && (
                                        <Button
                                            type="button"
                                            className="w-full sm:w-auto"
                                            onClick={() =>
                                                router.post(
                                                    payRent(lease.id).url,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Smartphone className="size-4" />
                                            {t('tenant.pay_amount', {
                                                amount: formatMoney(
                                                    lease.outstanding,
                                                    lease.currency,
                                                ),
                                            })}
                                        </Button>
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
                                                    {lease.payment_details
                                                        .paybill_number && (
                                                        <p>
                                                            {t(
                                                                'tenant.paybill',
                                                            )}
                                                            :{' '}
                                                            <span className="font-medium tabular-nums">
                                                                {
                                                                    lease
                                                                        .payment_details
                                                                        .paybill_number
                                                                }
                                                            </span>
                                                            {lease
                                                                .payment_details
                                                                .account_reference && (
                                                                <>
                                                                    {' '}
                                                                    ·{' '}
                                                                    {t(
                                                                        'tenant.account',
                                                                    )}{' '}
                                                                    <span className="font-medium">
                                                                        {
                                                                            lease
                                                                                .payment_details
                                                                                .account_reference
                                                                        }
                                                                    </span>
                                                                </>
                                                            )}
                                                        </p>
                                                    )}
                                                    {lease.payment_details
                                                        .till_number && (
                                                        <p>
                                                            {t('tenant.till')}:{' '}
                                                            <span className="font-medium tabular-nums">
                                                                {
                                                                    lease
                                                                        .payment_details
                                                                        .till_number
                                                                }
                                                            </span>
                                                        </p>
                                                    )}
                                                    {lease.payment_details
                                                        .notes && (
                                                        <p className="text-muted-foreground">
                                                            {
                                                                lease
                                                                    .payment_details
                                                                    .notes
                                                            }
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                </CardContent>
                            </Card>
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
                                        label={`${t('share.receipt')} · ${receipt.unit_name ?? ''} · ${receipt.paid_on ?? ''}`}
                                    />
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
