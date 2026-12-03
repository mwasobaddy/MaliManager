import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    CircleDashed,
    DoorOpen,
    Plus,
    ReceiptText,
} from 'lucide-react';
import { useState } from 'react';
import { SimpleAddChargeSheet } from '@/components/simple-add-charge-sheet';
import type { SimpleChargeUnit } from '@/components/simple-add-charge-sheet';
import { SimplePaymentSheet } from '@/components/simple-payment-sheet';
import type { SimplePaymentContext } from '@/components/simple-payment-sheet';
import { SimpleReceiptSheet } from '@/components/simple-receipt-sheet';
import type { SimpleReceipt } from '@/components/simple-receipt-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { overview as overviewIndex } from '@/routes/tenant';
import { index as chargesIndex } from '@/routes/tenant/charges';
import { index as propertiesIndex } from '@/routes/tenant/properties';
import { index as unitsIndex } from '@/routes/tenant/units';

type Status = 'paid' | 'partial' | 'not_paid' | 'vacant';

type UnitRow = {
    unit_id: number;
    unit_name: string;
    property_id: number | null;
    property_name: string | null;
    property_slug: string | null;
    tenant_name: string | null;
    tenant_phone: string | null;
    occupant_id: number | null;
    lease_id: number | null;
    status: Status;
    expected: string;
    paid: string;
    outstanding: string;
    currency: string;
};

type Props = {
    organization: { id: number; name: string; slug: string };
    greeting: string;
    currency: string;
    period: { year: number; month: number; label: string };
    show_totals: boolean;
    can_record_payments: boolean;
    counts: Record<Status, number>;
    total_units: number;
    summary: {
        expected: string;
        collected: string;
        outstanding: string;
        percent: number;
    } | null;
    units: UnitRow[];
    properties_count: number;
    payment_context: SimplePaymentContext | null;
    receipt: SimpleReceipt | null;
    charge_units: SimpleChargeUnit[];
    can_manage_charges: boolean;
    can_manage_units: boolean;
};

const STATUS = {
    paid: {
        label: 'status.paid',
        icon: CheckCircle2,
        variant: 'success' as const,
    },
    partial: {
        label: 'status.partial',
        icon: CircleDashed,
        variant: 'warning' as const,
    },
    not_paid: {
        label: 'status.not_paid',
        icon: AlertCircle,
        variant: 'danger' as const,
    },
    vacant: {
        label: 'status.vacant',
        icon: DoorOpen,
        variant: 'neutral' as const,
    },
};

const FILTERS: Array<{ key: Status | 'all'; label: string }> = [
    { key: 'all', label: 'home.all' },
    { key: 'not_paid', label: 'status.not_paid' },
    { key: 'partial', label: 'status.partial' },
    { key: 'vacant', label: 'status.vacant' },
    { key: 'paid', label: 'status.paid' },
];

export default function SimpleHome({
    greeting,
    currency,
    period,
    show_totals,
    can_record_payments,
    counts,
    total_units,
    summary,
    units,
    properties_count,
    payment_context,
    receipt,
    charge_units,
    can_manage_charges,
    can_manage_units,
}: Props) {
    const t = useT();
    const [filter, setFilter] = useState<Status | 'all'>('all');
    const { query, setOverlayParam } = useOverlayParam();
    const isChargeOpen = query.get('charge') === '1';
    const visible =
        filter === 'all'
            ? units
            : units.filter((unit) => unit.status === filter);

    function moveMonth(offset: number) {
        const date = new Date(period.year, period.month - 1 + offset, 1);

        router.get(
            overviewIndex().url,
            { year: date.getFullYear(), month: date.getMonth() + 1 },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t('home.title')} />

            <div className="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            {t('home.hello', { name: greeting })}
                        </p>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {period.label}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {total_units === 0
                                ? t('home.add_house')
                                : t('home.units_across', {
                                      units: total_units,
                                      unit_word:
                                          total_units === 1
                                              ? t('common.unit_one')
                                              : t('common.unit_many'),
                                      houses: properties_count,
                                      house_word:
                                          properties_count === 1
                                              ? t('common.house')
                                              : t('common.houses'),
                                  })}
                        </p>
                    </div>

                    <div className="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label={t('home.previous_month')}
                            onClick={() => moveMonth(-1)}
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label={t('home.next_month')}
                            onClick={() => moveMonth(1)}
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                </header>

                {(can_manage_charges || can_manage_units) && (
                    <div className="flex flex-wrap gap-2">
                        {can_manage_charges && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setOverlayParam('charge', '1', {
                                        only: ['charge_units'],
                                    })
                                }
                            >
                                <Plus className="size-4" />
                                {t('home.add_charge')}
                            </Button>
                        )}
                        {can_manage_charges && (
                            <Button asChild variant="ghost" size="sm">
                                <Link href={chargesIndex()}>
                                    <ReceiptText className="size-4" />
                                    {t('home.manage_charges')}
                                </Link>
                            </Button>
                        )}
                        {can_manage_units && (
                            <Button asChild variant="ghost" size="sm">
                                <Link href={unitsIndex()}>
                                    <DoorOpen className="size-4" />
                                    {t('home.manage_units')}
                                </Link>
                            </Button>
                        )}
                    </div>
                )}

                {show_totals && summary ? (
                    <section className="rounded-2xl bg-brand-primary-600 p-5 text-white shadow-sm">
                        <div className="flex items-start justify-between gap-4">
                            <div>
                                <p className="text-sm text-white/80">
                                    {t('home.collected_this_month')}
                                </p>
                                <p className="mt-1 text-2xl font-semibold tracking-tight">
                                    {formatMoney(summary.collected, currency)}
                                </p>
                                <p className="mt-1 text-sm text-white/80">
                                    {t('home.of_expected', {
                                        amount: formatMoney(
                                            summary.expected,
                                            currency,
                                        ),
                                    })}
                                </p>
                            </div>
                            <div className="rounded-full bg-white/15 px-3 py-1 text-sm font-semibold">
                                {summary.percent}%
                            </div>
                        </div>
                        <div className="mt-4 h-2 overflow-hidden rounded-full bg-white/20">
                            <div
                                className="h-full rounded-full bg-white transition-[width]"
                                style={{ width: `${summary.percent}%` }}
                            />
                        </div>
                        <p className="mt-2 text-sm text-white/80">
                            {t('home.status_summary', {
                                paid: counts.paid,
                                partial: counts.partial,
                                not_paid: counts.not_paid,
                                vacant: counts.vacant,
                            })}
                            {Number(summary.outstanding) > 0
                                ? ` · ${formatMoney(summary.outstanding, currency)} ${t('home.outstanding')}`
                                : ''}
                        </p>
                    </section>
                ) : (
                    <div className="rounded-2xl border border-border bg-card p-4 text-sm text-muted-foreground">
                        Record what tenants pay. Totals and reports stay with
                        the owner.
                    </div>
                )}

                <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
                    {FILTERS.map((item) => {
                        const count =
                            item.key === 'all' ? total_units : counts[item.key];

                        return (
                            <button
                                key={item.key}
                                type="button"
                                onClick={() => setFilter(item.key)}
                                className={cn(
                                    'shrink-0 rounded-full border px-3 py-1.5 text-sm font-medium transition-colors',
                                    filter === item.key
                                        ? 'border-brand-primary bg-brand-primary-100 text-primary-text'
                                        : 'border-border bg-card text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t(item.label)}{' '}
                                <span className="tabular-nums">{count}</span>
                            </button>
                        );
                    })}
                </div>

                {units.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                            <DoorOpen className="size-8 text-muted-foreground" />
                            <div>
                                <p className="font-medium">
                                    {properties_count === 0
                                        ? t('home.no_houses')
                                        : t('home.no_units_yet')}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {properties_count === 0
                                        ? t('home.add_house_hint')
                                        : t('home.open_house_hint')}
                                </p>
                            </div>
                            <Button asChild>
                                <Link href={propertiesIndex()}>
                                    <Plus className="size-4" />
                                    {properties_count === 0
                                        ? t('home.add_house')
                                        : t('home.open_houses')}
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : visible.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                        {t('home.no_units_group')}
                    </div>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {visible.map((unit) => (
                            <UnitCard
                                key={unit.unit_id}
                                unit={unit}
                                canRecord={can_record_payments}
                            />
                        ))}
                    </div>
                )}

                {!receipt && payment_context && (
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

                {isChargeOpen && !payment_context && !receipt && (
                    <SimpleAddChargeSheet
                        open
                        units={charge_units}
                        currency={currency}
                        onClose={() =>
                            setOverlayParam('charge', null, {
                                only: ['charge_units'],
                            })
                        }
                    />
                )}
            </div>
        </>
    );
}

function UnitCard({ unit, canRecord }: { unit: UnitRow; canRecord: boolean }) {
    const t = useT();
    const status = STATUS[unit.status];
    const owes = Number(unit.outstanding) > 0;

    return (
        <div className="overflow-hidden rounded-xl border border-border bg-card">
            <Link
                href={unitsIndex({
                    query: { mode: 'view', unit: unit.unit_id },
                })}
                prefetch
                className="block p-4 transition-colors hover:bg-muted/50"
            >
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <p className="truncate font-semibold">
                            {unit.unit_name}
                        </p>
                        <p className="truncate text-xs text-muted-foreground">
                            {unit.property_name}
                        </p>
                    </div>
                    <Badge variant={status.variant}>
                        <status.icon className="size-3" />
                        {t(status.label)}
                    </Badge>
                </div>

                <div className="mt-3 flex items-end justify-between gap-3">
                    <div className="min-w-0 text-sm">
                        <p className="truncate text-muted-foreground">
                            {unit.tenant_name ?? t('home.no_tenant')}
                        </p>
                        {unit.tenant_phone && (
                            <p className="truncate text-xs text-muted-foreground">
                                {unit.tenant_phone}
                            </p>
                        )}
                    </div>
                    <p
                        className={cn(
                            'shrink-0 text-sm font-medium tabular-nums',
                            owes
                                ? 'text-status-danger'
                                : 'text-muted-foreground',
                        )}
                    >
                        {unit.status === 'vacant'
                            ? '—'
                            : unit.status === 'paid'
                              ? t('home.paid_up')
                              : formatMoney(unit.outstanding, unit.currency)}
                    </p>
                </div>
            </Link>

            {canRecord &&
                unit.status !== 'vacant' &&
                unit.lease_id !== null && (
                    <div className="flex justify-end border-t border-border bg-muted/20 px-4 py-2">
                        <Link
                            href={overviewIndex({
                                query: { pay: unit.lease_id },
                            })}
                            className="text-sm font-medium text-primary-text hover:underline"
                        >
                            {t('home.record_payment')}
                        </Link>
                    </div>
                )}
        </div>
    );
}
