import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Gauge,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import ConfirmDeleteOverlay from '@/components/confirm-delete-overlay';
import InputError from '@/components/input-error';
import { SimpleEditMeterReadingSheet } from '@/components/simple-edit-meter-reading-sheet';
import type { MeterReadingRow } from '@/components/simple-edit-meter-reading-sheet';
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
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { index as chargesIndex } from '@/routes/tenant/charges';
import {
    destroy as destroyReading,
    index as meterIndex,
    store as storeReadings,
} from '@/routes/tenant/meter-readings';
import { update as updateServices } from '@/routes/tenant/meter-services';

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

type HistoryRow = MeterReadingRow;

type ServiceRow = {
    id?: number;
    name: string;
    unit_of_measure: string;
    default_rate: string;
    is_active: boolean;
};

type Props = {
    organization: { id: number; name: string; slug: string };
    period: { year: number; month: number; label: string };
    today: string;
    units: UnitRow[];
    history: HistoryRow[];
    unit_options: Array<{ id: number; label: string }>;
    services: ServiceRow[];
    filters: { unit_id: number | null };
    can_record: boolean;
    can_manage_services: boolean;
};

type ReadingInput = {
    lease_id: number;
    unit_id: number;
    current_reading: string;
    rate: string;
    is_reset: boolean;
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
    services,
    filters,
    can_record,
    can_manage_services,
}: Props) {
    const t = useT();
    const { query, setOverlayParam } = useOverlayParam();
    const activeServices = services.filter((item) => item.is_active);
    const defaultService = activeServices[0]?.name ?? 'Water';
    const [service, setService] = useState(defaultService);
    const [serviceRows, setServiceRows] = useState<ServiceRow[]>(services);
    const editing = history.find(
        (reading) => String(reading.id) === query.get('edit'),
    );
    const deleting = history.find(
        (reading) => String(reading.id) === query.get('delete'),
    );

    function defaultRateFor(name: string): string {
        const rate = services.find((item) => item.name === name)?.default_rate;

        return rate && Number(rate) > 0 ? rate : '';
    }
    const [inputs, setInputs] = useState<Record<number, ReadingInput>>(() =>
        Object.fromEntries(
            units.map((unit) => [
                unit.unit_id,
                {
                    lease_id: unit.lease_id,
                    unit_id: unit.unit_id,
                    current_reading: '',
                    rate:
                        rateFor(unit, defaultService) ||
                        defaultRateFor(defaultService),
                    is_reset: false,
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
                        rate: rateFor(unit, value) || defaultRateFor(value),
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
                is_reset: row.is_reset,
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

    function saveServices() {
        router.put(
            updateServices().url,
            {
                services: serviceRows.map((row) => ({
                    id: row.id,
                    name: row.name,
                    unit_of_measure: row.unit_of_measure,
                    default_rate: row.default_rate,
                    is_active: row.is_active,
                })),
            },
            { preserveScroll: true },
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
                                                {activeServices.map((item) => (
                                                    <SelectItem
                                                        key={item.id}
                                                        value={item.name}
                                                    >
                                                        {item.name}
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

                {can_manage_services && (
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            <div className="flex items-center justify-between gap-2">
                                <div>
                                    <h2 className="text-sm font-semibold">
                                        {t('meter.service_defaults')}
                                    </h2>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {t('meter.service_defaults_hint')}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setServiceRows((current) => [
                                            ...current,
                                            {
                                                name: '',
                                                unit_of_measure: 'unit',
                                                default_rate: '0.00',
                                                is_active: true,
                                            },
                                        ])
                                    }
                                >
                                    <Plus className="size-4" />
                                    {t('meter.add_service')}
                                </Button>
                            </div>

                            <div className="space-y-2">
                                {serviceRows.map((row, index) => (
                                    <div
                                        key={row.id ?? `new-${index}`}
                                        className="grid gap-2 rounded-lg border border-border p-2 sm:grid-cols-[1.2fr_0.8fr_0.8fr_auto]"
                                    >
                                        <Input
                                            aria-label={t('meter.service')}
                                            value={row.name}
                                            placeholder={t('meter.service')}
                                            onChange={(event) =>
                                                setServiceRows((current) =>
                                                    current.map((item, i) =>
                                                        i === index
                                                            ? {
                                                                  ...item,
                                                                  name: event
                                                                      .target
                                                                      .value,
                                                              }
                                                            : item,
                                                    ),
                                                )
                                            }
                                        />
                                        <Input
                                            aria-label={t('meter.unit')}
                                            value={row.unit_of_measure}
                                            placeholder={t('meter.unit')}
                                            onChange={(event) =>
                                                setServiceRows((current) =>
                                                    current.map((item, i) =>
                                                        i === index
                                                            ? {
                                                                  ...item,
                                                                  unit_of_measure:
                                                                      event
                                                                          .target
                                                                          .value,
                                                              }
                                                            : item,
                                                    ),
                                                )
                                            }
                                        />
                                        <Input
                                            aria-label={t('meter.default_rate')}
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            value={row.default_rate}
                                            onChange={(event) =>
                                                setServiceRows((current) =>
                                                    current.map((item, i) =>
                                                        i === index
                                                            ? {
                                                                  ...item,
                                                                  default_rate:
                                                                      event
                                                                          .target
                                                                          .value,
                                                              }
                                                            : item,
                                                    ),
                                                )
                                            }
                                        />
                                        <label className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <input
                                                type="checkbox"
                                                checked={row.is_active}
                                                onChange={(event) =>
                                                    setServiceRows((current) =>
                                                        current.map(
                                                            (item, i) =>
                                                                i === index
                                                                    ? {
                                                                          ...item,
                                                                          is_active:
                                                                              event
                                                                                  .target
                                                                                  .checked,
                                                                      }
                                                                    : item,
                                                        ),
                                                    )
                                                }
                                                className="size-4 accent-primary"
                                            />
                                            {t('meter.active')}
                                        </label>
                                    </div>
                                ))}
                            </div>

                            <Button
                                type="button"
                                size="sm"
                                onClick={saveServices}
                            >
                                {t('meter.save_services')}
                            </Button>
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
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        aria-label={t('meter.edit_reading')}
                                        onClick={() =>
                                            setOverlayParam(
                                                'edit',
                                                String(reading.id),
                                                { only: ['history'] },
                                            )
                                        }
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        className="text-status-danger-fg hover:bg-status-danger-bg"
                                        aria-label={t('meter.delete_reading')}
                                        onClick={() =>
                                            setOverlayParam(
                                                'delete',
                                                String(reading.id),
                                                { only: ['history'] },
                                            )
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {editing && (
                <SimpleEditMeterReadingSheet
                    reading={editing}
                    open
                    onClose={() =>
                        setOverlayParam('edit', null, { only: ['history'] })
                    }
                />
            )}

            {deleting && (
                <ConfirmDeleteOverlay
                    open
                    onOpenChange={(next) => {
                        if (!next) {
                            setOverlayParam('delete', null, {
                                only: ['history'],
                            });
                        }
                    }}
                    action={destroyReading(deleting.id).url}
                    title={t('meter.delete_title')}
                    description={t('meter.delete_hint')}
                />
            )}
        </>
    );
}
