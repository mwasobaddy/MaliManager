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
        label: 'Paid',
        icon: CheckCircle2,
        variant: 'success' as const,
    },
    partial: {
        label: 'Partial',
        icon: CircleDashed,
        variant: 'warning' as const,
    },
    not_paid: {
        label: 'Not paid',
        icon: AlertCircle,
        variant: 'danger' as const,
    },
    vacant: {
        label: 'Vacant',
        icon: DoorOpen,
        variant: 'neutral' as const,
    },
};

const FILTERS: Array<{ key: Status | 'all'; label: string }> = [
    { key: 'all', label: 'All' },
    { key: 'not_paid', label: 'Not paid' },
    { key: 'partial', label: 'Partial' },
    { key: 'vacant', label: 'Vacant' },
    { key: 'paid', label: 'Paid' },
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
            <Head title="Home" />

            <div className="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Hello, {greeting}
                        </p>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {period.label}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {total_units === 0
                                ? 'Add your first house to start.'
                                : `${total_units} unit${total_units === 1 ? '' : 's'} across ${properties_count} house${properties_count === 1 ? '' : 's'}.`}
                        </p>
                    </div>

                    <div className="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="Previous month"
                            onClick={() => moveMonth(-1)}
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="Next month"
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
                                Add charge
                            </Button>
                        )}
                        {can_manage_charges && (
                            <Button asChild variant="ghost" size="sm">
                                <Link href={chargesIndex()}>
                                    <ReceiptText className="size-4" />
                                    Manage charges
                                </Link>
                            </Button>
                        )}
                        {can_manage_units && (
                            <Button asChild variant="ghost" size="sm">
                                <Link href={unitsIndex()}>
                                    <DoorOpen className="size-4" />
                                    Manage units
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
                                    Collected this month
                                </p>
                                <p className="mt-1 text-2xl font-semibold tracking-tight">
                                    {formatMoney(summary.collected, currency)}
                                </p>
                                <p className="mt-1 text-sm text-white/80">
                                    of {formatMoney(summary.expected, currency)}{' '}
                                    expected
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
                            {counts.paid} paid · {counts.partial} partial ·{' '}
                            {counts.not_paid} not paid · {counts.vacant} vacant
                            {Number(summary.outstanding) > 0
                                ? ` · ${formatMoney(summary.outstanding, currency)} outstanding`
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
                                {item.label}{' '}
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
                                        ? 'No houses yet'
                                        : 'No units yet'}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {properties_count === 0
                                        ? 'Add a house, then its units, to see who has paid.'
                                        : 'Open a house to add its units and tenants.'}
                                </p>
                            </div>
                            <Button asChild>
                                <Link href={propertiesIndex()}>
                                    <Plus className="size-4" />
                                    {properties_count === 0
                                        ? 'Add a house'
                                        : 'Open houses'}
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                ) : visible.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                        No units in this group.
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
                        {status.label}
                    </Badge>
                </div>

                <div className="mt-3 flex items-end justify-between gap-3">
                    <div className="min-w-0 text-sm">
                        <p className="truncate text-muted-foreground">
                            {unit.tenant_name ?? 'No tenant'}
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
                              ? 'Paid up'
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
                            Record payment
                        </Link>
                    </div>
                )}
        </div>
    );
}
