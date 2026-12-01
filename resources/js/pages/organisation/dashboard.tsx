import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    DoorOpen,
    HandCoins,
    TriangleAlert,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import type { ComboPoint } from '@/components/dashboard/combo-chart';
import { ComboChart } from '@/components/dashboard/combo-chart';
import { StatsCards } from '@/components/dashboard/stats-cards';
import { PageHero } from '@/components/page-hero';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatMoney } from '@/lib/format-money';
import { dashboard, index } from '@/routes/tenant/properties';

const MONTHS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

type Organization = {
    id: number;
    name: string;
    slug: string;
    currency: string;
};

type Property = {
    id: number;
    name: string;
    slug: string;
    city: string | null;
    status: string;
    total_units: number;
    occupied: number;
    vacant: number;
    in_maintenance: number;
    occupancy_rate: number;
    rent_potential: number;
    open_maintenance: number;
    active_leases: number;
};

type ExpiringLease = {
    name: string;
    occupant: string | null;
    ends_at: string | null;
    days_left: number;
};

type Flag = {
    severity: string;
    message: string;
};

type OverdueLease = {
    id: number;
    occupant: string;
    unit: string | null;
    property: string;
    outstanding: string;
    days_overdue: number;
    currency: string | null;
};

type BudgetWatch = {
    property_id: number;
    property_name: string;
    budget: string | null;
    spent_mtd: string;
    over: boolean;
};

type VacantUnit = {
    id: number;
    unit: string;
    property: string;
};

type OpenIssue = {
    id: number;
    title: string;
    unit: string | null;
    property: string;
    priority: string;
    age_days: number;
};

type Answers = {
    arrears: OverdueLease[];
    vacant_units: VacantUnit[];
    open_issues: OpenIssue[];
};

type Props = {
    organization: Organization;
    available_years: number[];
    properties: Property[];
    properties_count: number;
    total_units: number;
    occupied: number;
    vacant: number;
    in_maintenance: number;
    open_maintenance: number;
    active_leases: number;
    staff_count: number;
    rent_potential: number;
    occupancy_rate: number;
    operations_monthly: ComboPoint[];
    expiring_leases: ExpiringLease[];
    overdue_leases: OverdueLease[];
    overdue_total: string;
    overdue_count: number;
    answers: Answers;
    flags: Flag[];
    budget_watch: BudgetWatch[];
    year: number | null;
    month: number | null;
};

export default function OrganizationDashboard({
    organization,
    available_years,
    properties,
    properties_count,
    total_units,
    staff_count,
    rent_potential,
    occupancy_rate,
    operations_monthly,
    expiring_leases,
    overdue_leases,
    overdue_total,
    overdue_count,
    answers,
    flags,
    budget_watch,
    year,
    month,
}: Props) {
    const page = usePage();
    const context = page.props.context;
    const canManageExpenses = (context?.permissions ?? []).includes(
        'expense.manage',
    );
    const overBudget = budget_watch.filter((b) => b.over);
    const [filterYear, setFilterYear] = useState<string>(
        year ? String(year) : '',
    );
    const [filterMonth, setFilterMonth] = useState<string>(
        month ? String(month) : '',
    );
    const pageUrl = page.url.split('?')[0];
    const updateFilters = (newYear: string, newMonth: string) => {
        setFilterYear(newYear);
        setFilterMonth(newMonth);

        const params: Record<string, string> = {};

        if (newYear) {
            params.year = newYear;
        }

        if (newMonth) {
            params.month = newMonth;
        }

        router.get(pageUrl, params, {
            preserveState: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title={`${organization.name} overview`} />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
                <PageHero
                    title={`${organization.name} overview`}
                    description={`${properties_count} ${properties_count === 1 ? 'property' : 'properties'} across your portfolio`}
                />

                <div className="flex flex-wrap items-center justify-between gap-4">
                    <p className="text-sm text-muted-foreground">
                        Filter the charts below by period.
                    </p>

                    <div className="flex items-center gap-2">
                        <Select
                            value={filterYear}
                            onValueChange={(value) =>
                                updateFilters(value, filterMonth)
                            }
                        >
                            <SelectTrigger
                                className="min-w-[100px]"
                                aria-label="Filter by year"
                            >
                                <SelectValue placeholder="All years" />
                            </SelectTrigger>
                            <SelectContent>
                                {available_years.map((y) => (
                                    <SelectItem key={y} value={String(y)}>
                                        {y}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select
                            value={filterMonth}
                            onValueChange={(value) =>
                                updateFilters(
                                    filterYear,
                                    value === 'all' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                className="min-w-[128px]"
                                aria-label="Filter by month"
                            >
                                <SelectValue placeholder="All months" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All months</SelectItem>
                                {MONTHS.map((name, index) => (
                                    <SelectItem
                                        key={index}
                                        value={String(index + 1)}
                                    >
                                        {name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <StatsCards
                    label="Portfolio overview"
                    summary={`${occupancy_rate}% occupied`}
                    items={[
                        {
                            label: 'Total Properties',
                            value: properties_count,
                            variant: 'accent',
                        },
                        {
                            label: 'Total Units',
                            value: total_units,
                            variant: 'accent',
                        },
                        {
                            label: 'Total Staff',
                            value: staff_count,
                            variant: 'primary',
                        },
                        {
                            label: 'Monthly Rent Potential',
                            value: formatMoney(
                                rent_potential,
                                organization.currency,
                            ),
                            variant: 'primary',
                        },
                    ]}
                />

                <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base font-medium">
                                <HandCoins className="size-4 text-muted-foreground" />
                                Who hasn&apos;t paid
                            </CardTitle>
                            <CardDescription>
                                {answers.arrears.length === 0
                                    ? 'Every active lease is paid up.'
                                    : 'Worst outstanding balances first.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {answers.arrears.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    Nothing owed right now.
                                </p>
                            ) : (
                                <ul className="space-y-3">
                                    {answers.arrears.map((lease) => (
                                        <li
                                            key={lease.id}
                                            className="flex items-center justify-between gap-4 text-sm"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {lease.occupant ||
                                                        'No occupant'}
                                                </p>
                                                <p className="truncate text-muted-foreground">
                                                    {lease.unit
                                                        ? `${lease.unit} · `
                                                        : ''}
                                                    {lease.property}
                                                </p>
                                            </div>
                                            <span className="shrink-0 font-medium tabular-nums">
                                                {formatMoney(
                                                    lease.outstanding,
                                                    lease.currency ??
                                                        organization.currency,
                                                )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base font-medium">
                                <DoorOpen className="size-4 text-muted-foreground" />
                                What&apos;s empty
                            </CardTitle>
                            <CardDescription>
                                {answers.vacant_units.length === 0
                                    ? 'Every unit is occupied.'
                                    : 'Vacant units ready to fill.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {answers.vacant_units.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    No vacant units right now.
                                </p>
                            ) : (
                                <ul className="space-y-3">
                                    {answers.vacant_units.map((unit) => (
                                        <li
                                            key={unit.id}
                                            className="flex items-center justify-between gap-4 text-sm"
                                        >
                                            <p className="truncate font-medium">
                                                {unit.unit}
                                            </p>
                                            <p className="shrink-0 truncate text-muted-foreground">
                                                {unit.property}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base font-medium">
                                <Wrench className="size-4 text-muted-foreground" />
                                What broke
                            </CardTitle>
                            <CardDescription>
                                {answers.open_issues.length === 0
                                    ? 'No open maintenance.'
                                    : 'Open requests, urgent first.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {answers.open_issues.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    Nothing broken right now.
                                </p>
                            ) : (
                                <ul className="space-y-3">
                                    {answers.open_issues.map((issue) => (
                                        <li
                                            key={issue.id}
                                            className="flex items-center justify-between gap-4 text-sm"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {issue.title}
                                                </p>
                                                <p className="truncate text-muted-foreground">
                                                    {issue.unit
                                                        ? `${issue.unit} · `
                                                        : ''}
                                                    {issue.property}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-2">
                                                <Badge
                                                    variant={
                                                        issue.priority ===
                                                            'urgent' ||
                                                        issue.priority ===
                                                            'high'
                                                            ? 'destructive'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {issue.priority}
                                                </Badge>
                                                <span className="text-muted-foreground tabular-nums">
                                                    {issue.age_days}d
                                                </span>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <ComboChart
                    title="Operations"
                    series={[
                        {
                            key: 'expenses',
                            label: 'Expenses',
                            color: 'var(--color-destructive)',
                            type: 'area',
                        },
                        {
                            key: 'maintenance',
                            label: 'Maintenance',
                            color: 'var(--color-warning)',
                            type: 'bar',
                        },
                        {
                            key: 'new_leases',
                            label: 'New leases',
                            color: 'var(--color-brand-accent)',
                            type: 'line',
                        },
                    ]}
                    data={operations_monthly}
                />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base font-medium">
                            Properties
                        </CardTitle>
                        <CardDescription>
                            How each asset is performing right now.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[720px] text-sm">
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="pr-4 pb-2 font-medium">
                                            Property
                                        </th>
                                        <th className="pr-4 pb-2 font-medium">
                                            Units
                                        </th>
                                        <th className="pr-4 pb-2 font-medium">
                                            Occupied
                                        </th>
                                        <th className="pr-4 pb-2 font-medium">
                                            Vacant
                                        </th>
                                        <th className="pr-4 pb-2 font-medium">
                                            Occupancy
                                        </th>
                                        <th className="pr-4 pb-2 font-medium">
                                            Open maintenance
                                        </th>
                                        <th className="pb-2 font-medium">
                                            Monthly rent
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {properties.map((property) => (
                                        <tr
                                            key={property.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="py-3 pr-4">
                                                <Link
                                                    href={dashboard(
                                                        property.slug,
                                                    )}
                                                    className="inline-flex items-center gap-1 font-medium text-foreground"
                                                >
                                                    {property.name}
                                                    {property.city && (
                                                        <span className="font-normal text-muted-foreground">
                                                            · {property.city}
                                                        </span>
                                                    )}
                                                </Link>
                                            </td>
                                            <td className="py-3 pr-4 tabular-nums">
                                                {property.total_units}
                                            </td>
                                            <td className="py-3 pr-4 text-status-success tabular-nums">
                                                {property.occupied}
                                                {property.in_maintenance >
                                                    0 && (
                                                    <span className="text-muted-foreground">
                                                        {' '}
                                                        +{' '}
                                                        {
                                                            property.in_maintenance
                                                        }{' '}
                                                        maint.
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3 pr-4 text-muted-foreground tabular-nums">
                                                {property.vacant}
                                            </td>
                                            <td className="py-3 pr-4 tabular-nums">
                                                {property.occupancy_rate}%
                                            </td>
                                            <td className="py-3 pr-4 tabular-nums">
                                                {property.open_maintenance}
                                            </td>
                                            <td className="py-3 tabular-nums">
                                                {formatMoney(
                                                    property.rent_potential,
                                                    organization.currency,
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base font-medium">
                                <HandCoins className="size-4 text-muted-foreground" />
                                Overdue rent
                            </CardTitle>
                            <CardDescription>
                                {overdue_count === 0
                                    ? 'Every active lease is paid up.'
                                    : `${formatMoney(overdue_total, organization.currency)} across ${overdue_count} ${overdue_count === 1 ? 'lease' : 'leases'}.`}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {overdue_leases.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    No overdue rent right now.
                                </p>
                            ) : (
                                <ul className="space-y-3">
                                    {overdue_leases.map((lease) => (
                                        <li
                                            key={lease.id}
                                            className="flex items-center justify-between gap-4 text-sm"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {lease.occupant ||
                                                        'No occupant'}
                                                </p>
                                                <p className="truncate text-muted-foreground">
                                                    {lease.unit
                                                        ? `${lease.unit} · `
                                                        : ''}
                                                    {lease.property}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-2">
                                                <span className="font-medium tabular-nums">
                                                    {formatMoney(
                                                        lease.outstanding,
                                                        lease.currency ??
                                                            organization.currency,
                                                    )}
                                                </span>
                                                <Badge
                                                    variant={
                                                        lease.days_overdue > 30
                                                            ? 'destructive'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {lease.days_overdue}d
                                                    overdue
                                                </Badge>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    {canManageExpenses && overBudget.length > 0 && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base font-medium">
                                    <TriangleAlert className="size-4 text-muted-foreground" />
                                    Over budget
                                </CardTitle>
                                <CardDescription>
                                    Approved and paid spend past this
                                    month&apos;s property budgets.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <ul className="space-y-3">
                                    {overBudget.map((b) => (
                                        <li
                                            key={b.property_id}
                                            className="flex items-center justify-between gap-4 text-sm"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {b.property_name}
                                                </p>
                                                <p className="truncate text-muted-foreground tabular-nums">
                                                    {formatMoney(
                                                        b.spent_mtd,
                                                        organization.currency,
                                                    )}{' '}
                                                    of{' '}
                                                    {formatMoney(
                                                        b.budget ?? '0.00',
                                                        organization.currency,
                                                    )}
                                                </p>
                                            </div>
                                            <Badge variant="destructive">
                                                Over budget
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base font-medium">
                                <CalendarClock className="size-4 text-muted-foreground" />
                                Expiring leases
                            </CardTitle>{' '}
                            <CardDescription>
                                Active leases ending in the next 60 days.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {expiring_leases.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    No leases are expiring soon.
                                </p>
                            ) : (
                                <ul className="space-y-3">
                                    {expiring_leases.map((lease, index) => (
                                        <li
                                            key={index}
                                            className="flex items-center justify-between gap-4 text-sm"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {lease.name}
                                                </p>
                                                <p className="text-muted-foreground">
                                                    {lease.occupant ||
                                                        'No occupant'}
                                                </p>
                                            </div>
                                            <Badge
                                                variant={
                                                    lease.days_left <= 14
                                                        ? 'destructive'
                                                        : 'secondary'
                                                }
                                            >
                                                {lease.days_left} days left
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base font-medium">
                                <TriangleAlert className="size-4 text-muted-foreground" />
                                Needs attention
                            </CardTitle>
                            <CardDescription>
                                Flags worth reviewing across your portfolio.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {flags.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    Nothing needs attention right now.
                                </p>
                            ) : (
                                <ul className="space-y-3">
                                    {flags.map((flag, index) => (
                                        <li
                                            key={index}
                                            className="flex items-start gap-2 text-sm"
                                        >
                                            <Wrench className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                            <span>{flag.message}</span>
                                            <Badge
                                                variant={
                                                    flag.severity === 'high'
                                                        ? 'destructive'
                                                        : 'secondary'
                                                }
                                                className="ml-auto shrink-0"
                                            >
                                                {flag.severity}
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

OrganizationDashboard.layout = {
    breadcrumbs: [
        {
            title: 'Properties',
            href: index(),
        },
        {
            title: 'Overview',
        },
    ],
};
