import { Head, Link } from '@inertiajs/react';
import { Building2, DoorOpen, Plus } from 'lucide-react';
import {
    SimpleAddUnitsSheet
    
} from '@/components/simple-add-units-sheet';
import type {SimpleUnitProperty} from '@/components/simple-add-units-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatMoney } from '@/lib/format-money';
import { index as propertiesIndex } from '@/routes/tenant/properties';

type UnitRow = {
    id: number;
    name: string;
    property_name: string | null;
    property_slug: string | null;
    status: string;
    rent: string;
    tenant_name: string | null;
    lease_id: number | null;
    currency: string;
};

type Props = {
    units: UnitRow[];
    properties: SimpleUnitProperty[];
    can_manage_units: boolean;
};

const STATUS: Record<
    string,
    { label: string; variant: 'success' | 'neutral' | 'warning' }
> = {
    occupied: { label: 'Occupied', variant: 'success' },
    vacant: { label: 'Vacant', variant: 'neutral' },
    maintenance: { label: 'Maintenance', variant: 'warning' },
};

export default function SimpleUnits({
    units,
    properties,
    can_manage_units,
}: Props) {
    const { query, setOverlayParam } = useOverlayParam();
    const isAddOpen = query.get('add') === '1';

    function openAdd() {
        setOverlayParam('add', '1', { only: ['properties'] });
    }

    function closeAdd() {
        setOverlayParam('add', null, { only: ['properties'] });
    }

    return (
        <>
            <Head title="Units" />

            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Units
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {units.length === 0
                                ? 'Add units to a house to start letting.'
                                : `${units.length} unit${units.length === 1 ? '' : 's'} across your houses.`}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {can_manage_units && (
                            <Button type="button" onClick={openAdd}>
                                <Plus className="size-4" />
                                Add units
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={propertiesIndex()}>
                                <Building2 className="size-4" />
                                Houses
                            </Link>
                        </Button>
                    </div>
                </header>

                {units.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                            <DoorOpen className="size-8 text-muted-foreground" />
                            <div>
                                <p className="font-medium">No units yet</p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Add units to a house, then move a tenant in.
                                </p>
                            </div>
                            {can_manage_units && (
                                <Button type="button" onClick={openAdd}>
                                    <Plus className="size-4" />
                                    Add units
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {units.map((unit) => {
                            const status = STATUS[unit.status] ?? STATUS.vacant;

                            return (
                                <div
                                    key={unit.id}
                                    className="rounded-xl border border-border bg-card p-4"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold">
                                                {unit.name}
                                            </p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {unit.property_name}
                                            </p>
                                        </div>
                                        <Badge variant={status.variant}>
                                            {status.label}
                                        </Badge>
                                    </div>
                                    <div className="mt-3 flex items-end justify-between gap-3">
                                        <p className="truncate text-sm text-muted-foreground">
                                            {unit.tenant_name ?? 'No tenant'}
                                        </p>
                                        <p className="shrink-0 text-sm font-medium tabular-nums">
                                            {formatMoney(
                                                unit.rent,
                                                unit.currency,
                                            )}
                                            <span className="text-xs font-normal text-muted-foreground">
                                                {' '}
                                                /mo
                                            </span>
                                        </p>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}

                {isAddOpen && (
                    <SimpleAddUnitsSheet
                        open
                        onClose={closeAdd}
                        properties={properties}
                    />
                )}
            </div>
        </>
    );
}
