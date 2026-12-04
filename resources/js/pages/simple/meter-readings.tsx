import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Gauge } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { index as chargesIndex } from '@/routes/tenant/charges';
import {
    index as meterIndex,
    store as storeReadings,
} from '@/routes/tenant/meter-readings';

type LastReading = { current_reading: string; rate: string };

type UnitRow = {
    lease_id: number;
    unit_id: number;
    unit_name: string | null;
    property_name: string | null;
    tenant_name: string | null;
    currency: string;
    last_readings: Record<string, LastReading>;
};

type HistoryRow = {
    id: number;
    date: string | null;
    name: string;
    unit_name: string | null;
    tenant_name: string | null;
    previous_reading: string;
    current_reading: string;
    consumption: string;
    rate: string;
    amount: string;
    currency: string;
};

type Props = {
    organization: { id: number; name: string; slug: string };
    period: { year: number; month: number; label: string };
    today: string;
    units: UnitRow[];
    history: HistoryRow[];
    unit_options: Array<{ id: number; label: string }>;
    service_names: string[];
    filters: { unit_id: number | null };
    can_record: boolean;
};

type ReadingInput = {
    lease_id: number;
    unit_id: number;
    current_reading: string;
    rate: string;
};

function previousFor(unit: UnitRow, name: string): string {
    return unit.last_readings[name]?.current_reading ?? '0.00';
}

function rateFor(unit: UnitRow, name: string): string {
    return unit.last_readings[name]?.rate ?? '';
}

export default function SimpleMeterReadings({
    period,
    today,
    units,
    history,
    unit_options,
    service_names,
    filters,
    can_record,
}: Props) {
    const t = useT();
    const [service, setService] = useState(service_names[0] ?? 'Water');
    const [inputs, setInputs] = useState<Record<number, ReadingInput>>(() =>
        Object.fromEntries(
            units.map((unit) => [
                unit.unit_id,
                {
                    lease_id: unit.lease_id,
                    unit_id: unit.unit_id,
                    current_reading: '',
                    rate: rateFor(unit, service_names[0] ?? 'Water'),
                },
            ]),
        ),
    );

    const form = useForm({
        name: service,
        read_on: today,
        rows: [] as ReadingInput[],
    });

    const rows = useMemo(
        () =>
            units
                .map((unit) => {
                    const input = inputs[unit.unit_id];

                    if (!input || input.current_reading.trim() === '') {
                        return null;
                    }

                    return {
                        ...input,
                        lease_id: unit.lease_id,
                        unit_id: unit.unit_id,
                        previous: previousFor(unit, service),
                        currency: unit.currency,
                        amount: (
                            (Number(input.current_reading) -
                                Number(previousFor(unit, service))) *
                            Number(input.rate || 0)
                        ).toFixed(2),
                    };
                })
                .filter((row): row is NonNullable<typeof row> => row !== null),
        [inputs, service, units],
    );

    function chooseService(value: string) {
        setService(value);
        form.setData('name', value);
        setInputs((current) =>
            Object.fromEntries(
                units.map((unit) => [
                    unit.unit_id,
                    {
                        ...(current[unit.unit_id] ?? {
                            lease_id: unit.lease_id,
                            unit_id: unit.unit_id,
                            current_reading: '',
                        }),
                        lease_id: unit.lease_id,
                        unit_id: unit.unit_id,
                        rate: rateFor(unit, value),
                    },
                ]),
            ),
        );
    }

    function updateInput(
        unitId: number,
        field: 'current_reading' | 'rate',
        value: string,
    ) {
        setInputs((current) => ({
            ...current,
            [unitId]: {
                ...current[unitId],
                [field]: value,
            },
        }));
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            name: service,
            rows: rows.map((row) => ({
                lease_id: row.lease_id,
                unit_id: row.unit_id,
                current_reading: row.current_reading,
                rate: row.rate,
            })),
        }));
        form.post(storeReadings().url, { preserveScroll: true });
    }

    function moveMonth(offset: number) {
        const date = new Date(period.year, period.month - 1 + offset, 1);
        router.get(
            meterIndex().url,
            {
                year: date.getFullYear(),
                month: date.getMonth() + 1,
                unit: filters.unit_id ?? undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    }

    function filterUnit(value: string) {
        router.get(
            meterIndex().url,
            {
                year: period.year,
                month: period.month,
                unit: value === 'all' ? undefined : value,
            },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t('meter.title')} />

            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={chargesIndex()}>
                            <ArrowLeft className="size-4" />
                            {t('charges.title')}
                        </Link>
                    </Button>
                    <h1 className="mt-2 text-2xl font-semibold tracking-tight">
                        {t('meter.title')}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('meter.subtitle')}
                    </p>
                </div>

                {can_record && (
                    <Card>
                        <CardContent className="space-y-4 pt-6">
                            <div className="flex items-center gap-2">
                                <Gauge className="size-4 text-muted-foreground" />
                                <h2 className="text-sm font-semibold">
                                    {t('meter.take_readings')}
                                </h2>
                            </div>

                            <form onSubmit={submit} className="space-y-4">
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label>{t('meter.service')}</Label>
                                        <Select
                                            value={service}
                                            onValueChange={chooseService}
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {service_names.map((name) => (
                                                    <SelectItem
                                                        key={name}
                                                        value={name}
                                                    >
                                                        {name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="read-on">
                                            {t('meter.read_on')}
                                        </Label>
                                        <Input
                                            id="read-on"
                                            type="date"
                                            value={form.data.read_on}
                                            onChange={(event) =>
                                                form.setData(
                                                    'read_on',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.read_on}
                                        />
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    {units.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            {t('meter.no_units')}
                                        </p>
                                    ) : (
                                        units.map((unit) => {
                                            const input = inputs[unit.unit_id];
                                            const previous = previousFor(
                                                unit,
                                                service,
                                            );
                                            const amount = input
                                                ? (
                                                      (Number(
                                                          input.current_reading ||
                                                              0,
                                                      ) -
                                                          Number(previous)) *
                                                      Number(input.rate || 0)
                                                  ).toFixed(2)
                                                : '0.00';

                                            return (
                                                <div
                                                    key={unit.unit_id}
                                                    className="grid gap-2 rounded-lg border border-border p-3 sm:grid-cols-[1.4fr_1fr_1fr_1fr]"
                                                >
                                                    <div className="min-w-0">
                                                        <p className="truncate text-sm font-medium">
                                                            {unit.unit_name} ·{' '}
                                                            {unit.tenant_name}
                                                        </p>
                                                        <p className="truncate text-xs text-muted-foreground">
                                                            {unit.property_name}
                                                        </p>
                                                    </div>
                                                    <div className="grid gap-1">
                                                        <Label className="text-xs">
                                                            {t(
                                                                'meter.previous',
                                                            )}
                                                        </Label>
                                                        <p className="flex h-9 items-center text-sm text-muted-foreground tabular-nums">
                                                            {previous}
                                                        </p>
                                                    </div>
                                                    <div className="grid gap-1">
                                                        <Label className="text-xs">
                                                            {t('meter.current')}
                                                        </Label>
                                                        <Input
                                                            type="number"
                                                            min={previous}
                                                            step="0.01"
                                                            inputMode="decimal"
                                                            value={
                                                                input?.current_reading ??
                                                                ''
                                                            }
                                                            onChange={(event) =>
                                                                updateInput(
                                                                    unit.unit_id,
                                                                    'current_reading',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-1">
                                                        <Label className="text-xs">
                                                            {t('meter.rate')}
                                                        </Label>
                                                        <Input
                                                            type="number"
                                                            min="0.01"
                                                            step="0.01"
                                                            inputMode="decimal"
                                                            value={
                                                                input?.rate ??
                                                                ''
                                                            }
                                                            onChange={(event) =>
                                                                updateInput(
                                                                    unit.unit_id,
                                                                    'rate',
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                    {Number(
                                                        input?.current_reading,
                                                    ) > 0 && (
                                                        <p className="text-xs text-muted-foreground sm:col-span-4">
                                                            {t('meter.amount')}:{' '}
                                                            <span className="font-medium text-foreground tabular-nums">
                                                                {formatMoney(
                                                                    amount,
                                                                    unit.currency,
                                                                )}
                                                            </span>
                                                        </p>
                                                    )}
                                                </div>
                                            );
                                        })
                                    )}
                                </div>

                                {form.errors.rows && (
                                    <InputError message={form.errors.rows} />
                                )}

                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing || rows.length === 0
                                    }
                                >
                                    {form.processing
                                        ? t('meter.saving')
                                        : t('meter.save_readings')}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <section>
                    <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-sm font-semibold">
                            {t('meter.history')}
                        </h2>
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
                            <span className="min-w-28 text-center text-sm font-medium">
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
                            <Select
                                value={
                                    filters.unit_id
                                        ? String(filters.unit_id)
                                        : 'all'
                                }
                                onValueChange={filterUnit}
                            >
                                <SelectTrigger className="w-40">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        {t('meter.all_units')}
                                    </SelectItem>
                                    {unit_options.map((unit) => (
                                        <SelectItem
                                            key={unit.id}
                                            value={String(unit.id)}
                                        >
                                            {unit.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    {history.length === 0 ? (
                        <Card>
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                {t('meter.no_history')}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                            {history.map((reading) => (
                                <div
                                    key={reading.id}
                                    className="flex items-center gap-3 p-3 text-sm"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {reading.unit_name ?? 'Unit'} ·{' '}
                                            {reading.name}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {reading.tenant_name}
                                            {reading.date
                                                ? ` · ${reading.date}`
                                                : ''}
                                            {` · ${reading.previous_reading} → ${reading.current_reading} (${reading.consumption})`}
                                        </p>
                                    </div>
                                    <span className="shrink-0 font-medium tabular-nums">
                                        {formatMoney(
                                            reading.amount,
                                            reading.currency,
                                        )}
                                    </span>
                                    <Badge variant="neutral">
                                        {t('meter.recorded')}
                                    </Badge>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
