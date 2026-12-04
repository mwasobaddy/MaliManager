import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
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
import * as meterRoutes from '@/routes/tenant/meter-readings';
const importRoute = meterRoutes.importMethod;
const exportRoute = meterRoutes.exportMethod;
import { update as updateServices } from '@/routes/tenant/meter-services';
import { update as updateOverrides } from '@/routes/tenant/meter-services/overrides';

type LastReading = { current_reading: string; rate: string };

type UnitRow = {
    lease_id: number;
    unit_id: number;
    property_id: number;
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

type PropertyService = ServiceRow & { id: number };

type OverrideRow = {
    meter_service_id: number;
    name: string;
    unit_of_measure: string;
    default_rate: string;
    is_active: boolean;
};

type PropertyOption = { id: number; name: string };

type Props = {
    organization: { id: number; name: string; slug: string };
    period: { year: number; month: number; label: string };
    today: string;
    units: UnitRow[];
    history: HistoryRow[];
    unit_options: Array<{ id: number; label: string }>;
    services: ServiceRow[];
    properties: PropertyOption[];
    property_services: Record<string, PropertyService[]>;
    overrides: Array<{
        property_id: number;
        meter_service_id: number;
        unit_of_measure: string | null;
        default_rate: string | null;
        is_active: boolean | null;
    }>;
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

function buildOverrideRows(
    services: ServiceRow[],
    overrides: Props['overrides'],
    propertyId: number,
): OverrideRow[] {
    return services.map((row) => {
        const override = overrides.find(
            (item) =>
                item.property_id === propertyId &&
                item.meter_service_id === row.id,
        );

        return {
            meter_service_id: row.id ?? 0,
            name: row.name,
            unit_of_measure: override?.unit_of_measure ?? '',
            default_rate: override?.default_rate ?? '',
            is_active: override?.is_active ?? row.is_active,
        };
    });
}

export default function SimpleMeterReadings({
    period,
    today,
    units,
    history,
    unit_options,
    services,
    properties,
    property_services,
    overrides,
    filters,
    can_record,
    can_manage_services,
}: Props) {
    const t = useT();
    const page = usePage<{ flash?: { import_errors?: string[] } }>();
    const { query, setOverlayParam } = useOverlayParam();
    const activeServiceNames = Array.from(
        new Set(
            Object.values(property_services)
                .flat()
                .filter((item) => item.is_active)
                .map((item) => item.name),
        ),
    );
    const defaultService = activeServiceNames[0] ?? 'Water';
    const [service, setService] = useState(defaultService);
    const [serviceRows, setServiceRows] = useState<ServiceRow[]>(services);
    const [overridePropertyId, setOverridePropertyId] = useState(
        properties[0]?.id ?? 0,
    );
    const [overrideRows, setOverrideRows] = useState<OverrideRow[]>(() =>
        buildOverrideRows(services, overrides, properties[0]?.id ?? 0),
    );

    function propertyService(propertyId: number, name: string) {
        return (property_services[String(propertyId)] ?? []).find(
            (item) => item.name === name,
        );
    }

    const editing = history.find(
        (reading) => String(reading.id) === query.get('edit'),
    );
    const deleting = history.find(
        (reading) => String(reading.id) === query.get('delete'),
    );

    function defaultRateFor(name: string, propertyId: number): string {
        const rate = propertyService(propertyId, name)?.default_rate;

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
                        defaultRateFor(defaultService, unit.property_id),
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
    const importForm = useForm({
        name: service,
        read_on: today,
        file: null as File | null,
    });

    function submitImport(event: FormEvent) {
        event.preventDefault();
        importForm.transform((data) => ({
            ...data,
            name: service,
            read_on: form.data.read_on,
        }));
        importForm.post(importRoute().url, {
            preserveScroll: true,
            forceFormData: true,
        });
    }

    const serviceUnits = units.filter(
        (unit) =>
            propertyService(unit.property_id, service)?.is_active ?? false,
    );

    const rows = useMemo(
        () =>
            serviceUnits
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
        [inputs, service, serviceUnits],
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
                        rate:
                            rateFor(unit, value) ||
                            defaultRateFor(value, unit.property_id),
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

    function saveOverrides() {
        router.put(
            updateOverrides().url,
            {
                property_id: overridePropertyId,
                services: overrideRows
                    .filter((row) => row.meter_service_id > 0)
                    .map((row) => ({
                        meter_service_id: row.meter_service_id,
                        unit_of_measure: row.unit_of_measure || null,
                        default_rate: row.default_rate || null,
                        is_active: row.is_active,
                    })),
            },
            { preserveScroll: true },
        );
    }

    function chooseOverrideProperty(value: string) {
        const propertyId = Number(value);
        setOverridePropertyId(propertyId);
        setOverrideRows(buildOverrideRows(services, overrides, propertyId));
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
                    <div className="mt-3 flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={
                                    meterRoutes.template({
                                        query: { name: service },
                                    }).url
                                }
                            >
                                <ArrowLeft className="size-4 rotate-90" />
                                {t('meter.download_template')}
                            </a>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={
                                    exportRoute({
                                        query: {
                                            year: period.year,
                                            month: period.month,
                                            unit: filters.unit_id ?? undefined,
                                        },
                                    }).url
                                }
                            >
                                <ArrowLeft className="size-4 -rotate-90" />
                                {t('meter.export_csv')}
                            </a>
                        </Button>
                    </div>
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
                                                {activeServiceNames.map(
                                                    (name) => (
                                                        <SelectItem
                                                            key={name}
                                                            value={name}
                                                        >
                                                            {name}
                                                        </SelectItem>
                                                    ),
                                                )}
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
                                    {serviceUnits.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            {t('meter.no_units')}
                                        </p>
                                    ) : (
                                        serviceUnits.map((unit) => {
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

                            <div className="space-y-2 border-t border-border pt-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p className="text-sm font-medium">
                                            {t('meter.property_overrides')}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {t('meter.override_hint')}
                                        </p>
                                    </div>
                                    <Select
                                        value={String(overridePropertyId)}
                                        onValueChange={chooseOverrideProperty}
                                    >
                                        <SelectTrigger className="w-44">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {properties.map((property) => (
                                                <SelectItem
                                                    key={property.id}
                                                    value={String(property.id)}
                                                >
                                                    {property.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-2">
                                    {overrideRows.map((row, index) => (
                                        <div
                                            key={row.meter_service_id}
                                            className="grid gap-2 rounded-lg border border-border p-2 sm:grid-cols-[1fr_1fr_1fr_auto]"
                                        >
                                            <p className="flex items-center text-sm font-medium">
                                                {row.name}
                                            </p>
                                            <Input
                                                aria-label={`${row.name} ${t('meter.unit')}`}
                                                placeholder={t('meter.inherit')}
                                                value={row.unit_of_measure}
                                                onChange={(event) =>
                                                    setOverrideRows((current) =>
                                                        current.map(
                                                            (item, i) =>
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
                                                aria-label={`${row.name} ${t('meter.default_rate')}`}
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                placeholder={t('meter.inherit')}
                                                value={row.default_rate}
                                                onChange={(event) =>
                                                    setOverrideRows((current) =>
                                                        current.map(
                                                            (item, i) =>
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
                                            <label className="flex items-center gap-2 text-xs">
                                                <input
                                                    type="checkbox"
                                                    checked={row.is_active}
                                                    onChange={(event) =>
                                                        setOverrideRows(
                                                            (current) =>
                                                                current.map(
                                                                    (
                                                                        item,
                                                                        i,
                                                                    ) =>
                                                                        i ===
                                                                        index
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
                                    variant="outline"
                                    onClick={saveOverrides}
                                >
                                    {t('meter.save_overrides')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {can_record && (
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            <div>
                                <h2 className="text-sm font-semibold">
                                    {t('meter.import_csv')}
                                </h2>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    {t('meter.import_hint')}
                                </p>
                            </div>

                            {page.props.flash?.import_errors && (
                                <div className="rounded-lg border border-status-danger-bg bg-status-danger-bg p-3 text-xs text-status-danger-fg">
                                    <p className="font-medium">
                                        {t('meter.import_errors')}
                                    </p>
                                    <ul className="mt-1 list-disc space-y-1 pl-4">
                                        {page.props.flash.import_errors.map(
                                            (error) => (
                                                <li key={error}>{error}</li>
                                            ),
                                        )}
                                    </ul>
                                </div>
                            )}

                            <form
                                onSubmit={submitImport}
                                className="flex flex-wrap items-end gap-2"
                            >
                                <div className="grid gap-1">
                                    <Label htmlFor="meter-csv">
                                        {t('meter.import_csv')}
                                    </Label>
                                    <Input
                                        id="meter-csv"
                                        type="file"
                                        accept=".csv,text/csv"
                                        onChange={(event) =>
                                            importForm.setData(
                                                'file',
                                                event.target.files?.[0] ?? null,
                                            )
                                        }
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={
                                        importForm.processing ||
                                        importForm.data.file === null
                                    }
                                >
                                    {importForm.processing
                                        ? t('meter.saving')
                                        : t('meter.import_csv')}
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
