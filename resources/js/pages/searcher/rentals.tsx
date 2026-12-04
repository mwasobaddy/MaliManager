import { Form, Head, Link, router } from '@inertiajs/react';
import {
    Building2,
    CalendarRange,
    History,
    Home,
    ReceiptText,
    Smartphone,
} from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ShareDocumentButton } from '@/components/share-document-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import {
    destroy as destroyMoveOutNotice,
    store as storeMoveOutNotice,
} from '@/routes/searcher/move-out-notices';
import { store as payRent } from '@/routes/searcher/rent-stk';

type Lease = {
    id: number;
    property_name: string | null;
    unit_name: string | null;
    organization_name: string | null;
    starts_at: string | null;
    ends_at: string | null;
    rent_amount: number | null;
    rent_frequency: string | null;
    currency: string | null;
    deposit: number | null;
    agreement_text: string | null;
    agreement_share_url: string | null;
    agreement_pdf_url: string | null;
    status: string;
    duration_in_days: number | null;
    total_cost: number | null;
    is_active: boolean;
    outstanding: string;
    due_on: string | null;
    is_overdue: boolean;
    can_stk: boolean;
    move_out_notice: {
        id: number;
        move_out_date: string;
        note: string | null;
    } | null;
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
    leases: Lease[];
    receipts: Receipt[];
    receipt_pagination: ReceiptPagination | null;
};

const FREQUENCY_KEYS: Record<string, string> = {
    daily: 'tenant.per_day',
    weekly: 'tenant.per_week',
    monthly: 'tenant.per_month',
    yearly: 'tenant.per_year',
};

export default function SearcherRentals({
    leases,
    receipts,
    receipt_pagination,
}: Props) {
    const t = useT();
    const [tab, setTab] = useState<'current' | 'history'>('current');

    const current = leases.filter((lease) => lease.is_active);
    const history = leases.filter((lease) => !lease.is_active);
    const primary = current[0] ?? null;
    const visible = tab === 'current' ? current : history;

    return (
        <>
            <Head title={t('tenant.title')} />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        variant="small"
                        level="h1"
                        title={t('tenant.title')}
                        description={t('tenant.subtitle')}
                    />
                    <div className="flex items-center gap-2">
                        <Button
                            variant={tab === 'current' ? 'default' : 'outline'}
                            size="sm"
                            onClick={() => setTab('current')}
                        >
                            <Home className="size-4" />
                            {t('tenant.current')} ({current.length})
                        </Button>
                        <Button
                            variant={tab === 'history' ? 'default' : 'outline'}
                            size="sm"
                            onClick={() => setTab('history')}
                        >
                            <History className="size-4" />
                            {t('tenant.history')} ({history.length})
                        </Button>
                    </div>
                </div>

                {primary && (
                    <section className="rounded-2xl bg-brand-primary-600 p-5 text-white shadow-sm">
                        <p className="text-sm text-white/80">
                            {t('tenant.hero_label')}
                        </p>
                        <p className="mt-1 text-3xl font-semibold tracking-tight tabular-nums">
                            {formatMoney(primary.outstanding, primary.currency)}
                        </p>
                        <p className="mt-1 text-sm text-white/80">
                            {t('tenant.hero_unit', {
                                unit: primary.unit_name ?? t('tenant.unit'),
                                property: primary.property_name ?? '',
                            })}
                        </p>
                        {primary.due_on && (
                            <p className="text-sm text-white/80">
                                {t('tenant.due_on', { date: primary.due_on })}
                            </p>
                        )}
                        {current.length > 1 && (
                            <p className="text-xs text-white/70">
                                {t('tenant.hero_multiple', {
                                    count: current.length,
                                })}
                            </p>
                        )}
                        {primary.can_stk && (
                            <Button
                                type="button"
                                className="mt-4 w-full bg-white text-primary-text hover:bg-white/90 sm:w-auto"
                                onClick={() =>
                                    router.post(
                                        payRent(primary.id).url,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Smartphone className="size-4" />
                                {t('tenant.pay_now')}{' '}
                                {formatMoney(
                                    primary.outstanding,
                                    primary.currency,
                                )}
                            </Button>
                        )}
                    </section>
                )}

                {visible.length === 0 ? (
                    <Card>
                        <CardContent className="py-16 text-center">
                            <Building2 className="mx-auto size-10 text-muted-foreground" />
                            <p className="mt-4 font-medium">
                                {tab === 'current'
                                    ? t('tenant.no_active')
                                    : t('tenant.no_history')}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('tenant.no_rentals_hint')}
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {visible.map((lease) => (
                            <Card key={lease.id}>
                                <CardHeader>
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <CardTitle className="text-base">
                                                {lease.unit_name ??
                                                    t('tenant.unit')}
                                                {lease.property_name ? (
                                                    <span className="font-normal text-muted-foreground">
                                                        {' '}
                                                        · {lease.property_name}
                                                    </span>
                                                ) : null}
                                            </CardTitle>
                                            <CardDescription>
                                                {lease.organization_name ??
                                                    t('tenant.organization')}
                                            </CardDescription>
                                        </div>
                                        <Badge
                                            variant={
                                                lease.is_active
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {lease.is_active
                                                ? t('tenant.active')
                                                : t('tenant.ended')}
                                        </Badge>
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-3 text-sm">
                                    <div className="flex items-center gap-2 text-muted-foreground">
                                        <CalendarRange className="size-4" />
                                        <span>
                                            {lease.starts_at ?? '—'}
                                            {' → '}
                                            {lease.ends_at ??
                                                t('tenant.present')}
                                        </span>
                                        {lease.duration_in_days !== null ? (
                                            <span className="ml-auto">
                                                {lease.duration_in_days}{' '}
                                                {t('tenant.days')}
                                            </span>
                                        ) : null}
                                    </div>

                                    <Separator />

                                    <div className="grid grid-cols-2 gap-3">
                                        <div>
                                            <p className="text-muted-foreground">
                                                {t('tenant.rent')}
                                            </p>
                                            <p className="font-medium">
                                                {formatMoney(
                                                    lease.rent_amount,
                                                    lease.currency,
                                                )}
                                                {lease.rent_frequency
                                                    ? ` ${t(FREQUENCY_KEYS[lease.rent_frequency] ?? '')}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground">
                                                {t('tenant.deposit')}
                                            </p>
                                            <p className="font-medium">
                                                {formatMoney(
                                                    lease.deposit,
                                                    lease.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="col-span-2">
                                            <p className="text-muted-foreground">
                                                {t('tenant.total_cost')}
                                            </p>
                                            <p className="font-medium">
                                                {formatMoney(
                                                    lease.total_cost,
                                                    lease.currency,
                                                )}
                                            </p>
                                        </div>
                                        {lease.is_active && (
                                            <div className="col-span-2">
                                                <p className="text-muted-foreground">
                                                    {t('tenant.balance_due')}
                                                </p>
                                                <p className="font-medium tabular-nums">
                                                    {lease.outstanding !==
                                                    '0.00' ? (
                                                        <span className="text-status-danger">
                                                            {formatMoney(
                                                                Number(
                                                                    lease.outstanding,
                                                                ),
                                                                lease.currency,
                                                            )}
                                                        </span>
                                                    ) : (
                                                        t('tenant.paid_up')
                                                    )}
                                                </p>
                                            </div>
                                        )}
                                    </div>

                                    {lease.is_active && lease.can_stk && (
                                        <div className="rounded-lg border border-border bg-muted/40 p-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <p className="text-sm font-medium">
                                                        {t(
                                                            'tenant.pay_with_mpesa',
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {t('tenant.pay_hint')}
                                                    </p>
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(
                                                            payRent(lease.id)
                                                                .url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Smartphone className="size-4" />
                                                    {t('tenant.pay_now')}{' '}
                                                    {formatMoney(
                                                        lease.outstanding,
                                                        lease.currency,
                                                    )}
                                                </Button>
                                            </div>
                                        </div>
                                    )}

                                    {lease.is_active && (
                                        <MoveOutSection lease={lease} />
                                    )}

                                    {lease.payment_details &&
                                    (lease.payment_details.paybill_number ||
                                        lease.payment_details.till_number ||
                                        lease.payment_details.notes) ? (
                                        <>
                                            <Separator />
                                            <div>
                                                <p className="mb-1 text-muted-foreground">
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
                                        </>
                                    ) : null}

                                    {lease.agreement_text ? (
                                        <>
                                            <Separator />
                                            <div>
                                                <div className="mb-1 flex items-center justify-between gap-2">
                                                    <p className="text-muted-foreground">
                                                        {t('tenant.agreement')}
                                                    </p>
                                                    {lease.agreement_share_url && (
                                                        <ShareDocumentButton
                                                            url={
                                                                lease.agreement_share_url
                                                            }
                                                            pdfUrl={
                                                                lease.agreement_pdf_url ??
                                                                undefined
                                                            }
                                                            label={`${t('share.agreement')} · ${lease.unit_name ?? ''}`}
                                                        />
                                                    )}
                                                </div>
                                                {/* Sanitized server-side on save (formatting allowlist). */}
                                                <div
                                                    className="prose prose-sm max-w-none text-xs"
                                                    dangerouslySetInnerHTML={{
                                                        __html: lease.agreement_text,
                                                    }}
                                                />
                                            </div>
                                        </>
                                    ) : null}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                {receipts.length > 0 && (
                    <section>
                        <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                            <ReceiptText className="size-4" />
                            {t('tenant.receipts')}
                        </h2>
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
                                </div>
                            ))}
                        </div>
                        {receipt_pagination && (
                            <div className="mt-3 flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                <span>
                                    {receipt_pagination.current_page}/
                                    {receipt_pagination.last_page} ·{' '}
                                    {receipt_pagination.total}
                                </span>
                                <div className="flex gap-2">
                                    {receipt_pagination.prev_url ? (
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link
                                                href={
                                                    receipt_pagination.prev_url
                                                }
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
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link
                                                href={
                                                    receipt_pagination.next_url
                                                }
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
                )}
            </div>
        </>
    );
}

/**
 * Thirty days notice, given from the couch: the tenant picks a move-out
 * day (never sooner than 30 days out — the field enforces it and so does
 * the server) and the landlord sees it on their dashboard.
 */
function MoveOutSection({ lease }: { lease: Lease }) {
    const t = useT();
    const [isOpen, setIsOpen] = useState(false);
    const [minDate] = useState(() => {
        const date = new Date();
        date.setDate(date.getDate() + 30);

        return date.toISOString().slice(0, 10);
    });

    if (lease.move_out_notice) {
        return (
            <>
                <Separator />
                <div className="rounded-lg border border-border-strong p-3">
                    <p className="text-sm font-medium">
                        {t('tenant.notice_given', {
                            date: lease.move_out_notice.move_out_date,
                        })}
                    </p>
                    {lease.move_out_notice.note && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            {lease.move_out_notice.note}
                        </p>
                    )}
                    <Form
                        {...destroyMoveOutNotice.form(lease.move_out_notice.id)}
                        options={{ preserveScroll: true }}
                        className="mt-2"
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                size="sm"
                                variant="outline"
                                disabled={processing}
                            >
                                {t('tenant.withdraw_notice')}
                            </Button>
                        )}
                    </Form>
                </div>
            </>
        );
    }

    return (
        <>
            <Separator />
            <div>
                {!isOpen ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setIsOpen(true)}
                    >
                        {t('tenant.give_notice')}
                    </Button>
                ) : (
                    <Form
                        {...storeMoveOutNotice.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setIsOpen(false)}
                        className="grid gap-2 rounded-lg border border-border-strong p-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="lease_id"
                                    value={lease.id}
                                />
                                <Label htmlFor={`move-out-${lease.id}`}>
                                    {t('tenant.move_out_date')}
                                </Label>
                                <Input
                                    id={`move-out-${lease.id}`}
                                    name="move_out_date"
                                    type="date"
                                    min={minDate}
                                    defaultValue=""
                                    required
                                />
                                <InputError message={errors.move_out_date} />
                                <Label htmlFor={`move-out-note-${lease.id}`}>
                                    {t('tenant.note')}
                                </Label>
                                <Textarea
                                    id={`move-out-note-${lease.id}`}
                                    name="note"
                                    rows={2}
                                    maxLength={1000}
                                    placeholder={t('tenant.note_placeholder')}
                                />
                                <InputError message={errors.note} />
                                <InputError message={errors.lease_id} />
                                <div className="flex gap-2">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={processing}
                                    >
                                        {t('tenant.send_notice')}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => setIsOpen(false)}
                                    >
                                        {t('tenant.cancel')}
                                    </Button>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {t('tenant.notice_hint')}
                                </p>
                            </>
                        )}
                    </Form>
                )}
            </div>
        </>
    );
}
