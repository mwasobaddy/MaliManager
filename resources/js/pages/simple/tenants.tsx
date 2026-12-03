import { Head, Link, router } from '@inertiajs/react';
import {
    Banknote,
    Building2,
    CalendarClock,
    LogOut,
    Plus,
    Search,
    UserRound,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { SimpleAddTenantSheet } from '@/components/simple-add-tenant-sheet';
import type { SimplePropertyOption } from '@/components/simple-add-tenant-sheet';
import { SimpleMoveOutSheet } from '@/components/simple-move-out-sheet';
import type { SimpleMoveOutContext } from '@/components/simple-move-out-sheet';
import { SimplePaymentPlanSheet } from '@/components/simple-payment-plan-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { overview as overviewIndex } from '@/routes/tenant';
import { index as occupantsIndex } from '@/routes/tenant/occupants';
import { index as propertiesIndex } from '@/routes/tenant/properties';
import { index as tenantsIndex } from '@/routes/tenant/tenants';
import { index as unitsIndex } from '@/routes/tenant/units';

type TenantRow = {
    lease_id: number;
    occupant_id: number | null;
    name: string;
    phone: string | null;
    property_name: string | null;
    property_slug: string | null;
    unit_name: string | null;
    outstanding: string;
    overdue: boolean;
    currency: string;
    payment_plan: {
        id: number;
        total_amount: string;
        paid_amount: string;
        remaining: string;
        installments_count: number;
        paid_count: number;
        next_due: string | null;
        next_amount: string | null;
    } | null;
};

type Props = {
    organization: { id: number; name: string; slug: string };
    currency: string;
    search: string;
    tenants: TenantRow[];
    count: number;
    properties: SimplePropertyOption[];
    can_create_tenant: boolean;
    can_move_out: boolean;
    can_manage_plans: boolean;
    move_context: SimpleMoveOutContext | null;
};

export default function SimpleTenants({
    currency,
    search,
    tenants,
    count,
    properties,
    can_create_tenant,
    can_move_out,
    can_manage_plans,
    move_context,
}: Props) {
    const t = useT();
    const [term, setTerm] = useState(search);
    const { query, setOverlayParam } = useOverlayParam();
    const isAddOpen = query.get('add') === '1' && move_context === null;
    const planTenant = tenants.find(
        (tenant) => String(tenant.lease_id) === query.get('plan'),
    );

    function submit(event: FormEvent) {
        event.preventDefault();

        router.get(
            tenantsIndex().url,
            { search: term.trim() || undefined },
            { preserveState: true, preserveScroll: true },
        );
    }

    function openAdd() {
        setOverlayParam('add', '1', { only: ['properties'] });
    }

    function closeAdd() {
        setOverlayParam('add', null, { only: ['properties'] });
    }

    function openMoveOut(occupantId: number) {
        setOverlayParam('move', String(occupantId), {
            only: ['move_context'],
        });
    }

    function closeMoveOut() {
        setOverlayParam('move', null, { only: ['move_context'] });
    }

    function openPlan(leaseId: number) {
        setOverlayParam('plan', String(leaseId), { only: ['tenants'] });
    }

    function closePlan() {
        setOverlayParam('plan', null, { only: ['tenants'] });
    }

    return (
        <>
            <Head title={t('tenants.title')} />

            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {t('tenants.title')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {count === 0
                                ? t('tenants.subtitle_all')
                                : t('tenants.subtitle', { count }, count)}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {can_create_tenant && (
                            <Button type="button" onClick={openAdd}>
                                <Plus className="size-4" />
                                {t('tenants.add_tenant')}
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={propertiesIndex()}>
                                <Building2 className="size-4" />
                                {t('tenants.houses')}
                            </Link>
                        </Button>
                    </div>
                </header>

                <form onSubmit={submit} className="flex gap-2">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={term}
                            onChange={(event) => setTerm(event.target.value)}
                            placeholder={t('tenants.search_placeholder')}
                            aria-label={t('tenants.search_aria')}
                            className="pl-9"
                        />
                    </div>
                    <Button type="submit" variant="secondary">
                        {t('common.search')}
                    </Button>
                </form>

                {tenants.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                            <Users className="size-8 text-muted-foreground" />
                            <div>
                                <p className="font-medium">
                                    {search
                                        ? t('tenants.no_match')
                                        : t('tenants.empty')}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {search
                                        ? t('tenants.try_search')
                                        : t('tenants.add_first')}
                                </p>
                            </div>
                            {can_create_tenant ? (
                                <Button type="button" onClick={openAdd}>
                                    <Plus className="size-4" />
                                    {t('tenants.add_tenant')}
                                </Button>
                            ) : (
                                <Button asChild>
                                    <Link href={propertiesIndex()}>
                                        <Building2 className="size-4" />
                                        {t('tenants.choose_house')}
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                        {tenants.map((tenant) => {
                            const href =
                                tenant.occupant_id !== null &&
                                tenant.property_slug !== null
                                    ? occupantsIndex(tenant.property_slug, {
                                          query: {
                                              mode: 'view',
                                              occupant: tenant.occupant_id,
                                          },
                                      })
                                    : unitsIndex();

                            return (
                                <div
                                    key={tenant.lease_id}
                                    className="flex items-center gap-2 p-3 transition-colors hover:bg-muted/40 sm:gap-3 sm:p-4"
                                >
                                    <Link
                                        href={href}
                                        prefetch
                                        className="flex min-w-0 flex-1 items-center gap-3"
                                    >
                                        <span className="grid size-10 shrink-0 place-items-center rounded-full bg-brand-primary-100 text-primary-text">
                                            <UserRound className="size-5" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-2">
                                                <p className="truncate font-medium">
                                                    {tenant.name}
                                                </p>
                                                {tenant.overdue && (
                                                    <Badge variant="danger">
                                                        Owes
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {tenant.unit_name}
                                                {tenant.property_name
                                                    ? ` · ${tenant.property_name}`
                                                    : ''}
                                                {tenant.phone
                                                    ? ` · ${tenant.phone}`
                                                    : ''}
                                            </p>
                                            {tenant.payment_plan && (
                                                <p className="truncate text-xs font-medium text-primary-text">
                                                    {t('plan.progress', {
                                                        paid: tenant
                                                            .payment_plan
                                                            .paid_count,
                                                        count: tenant
                                                            .payment_plan
                                                            .installments_count,
                                                    })}
                                                    {tenant.payment_plan
                                                        .next_amount &&
                                                        tenant.payment_plan
                                                            .next_due &&
                                                        ` · ${t('plan.next', {
                                                            amount: formatMoney(
                                                                tenant
                                                                    .payment_plan
                                                                    .next_amount,
                                                                tenant
                                                                    .payment_plan
                                                                    .next_due
                                                                    ? tenant.currency
                                                                    : tenant.currency,
                                                            ),
                                                            date: tenant
                                                                .payment_plan
                                                                .next_due,
                                                        })}`}
                                                </p>
                                            )}
                                        </div>
                                    </Link>

                                    <div className="flex shrink-0 items-center gap-1">
                                        <p
                                            className={
                                                tenant.overdue
                                                    ? 'pr-1 text-sm font-medium text-status-danger tabular-nums'
                                                    : 'pr-1 text-sm text-muted-foreground tabular-nums'
                                            }
                                        >
                                            {tenant.overdue
                                                ? formatMoney(
                                                      tenant.outstanding,
                                                      tenant.currency,
                                                  )
                                                : t('tenants.paid_up')}
                                        </p>
                                        {can_manage_plans &&
                                            tenant.payment_plan === null &&
                                            Number(tenant.outstanding) > 0 && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        openPlan(
                                                            tenant.lease_id,
                                                        )
                                                    }
                                                    aria-label={t('plan.title')}
                                                    className="grid size-9 place-items-center rounded-full text-muted-foreground transition-colors hover:bg-brand-primary-100 hover:text-primary-text"
                                                >
                                                    <CalendarClock className="size-4" />
                                                </button>
                                            )}
                                        <Link
                                            href={overviewIndex({
                                                query: { pay: tenant.lease_id },
                                            })}
                                            aria-label={t(
                                                'tenants.record_payment_for',
                                                { name: tenant.name },
                                            )}
                                            className="grid size-9 place-items-center rounded-full text-muted-foreground transition-colors hover:bg-brand-primary-100 hover:text-primary-text"
                                        >
                                            <Banknote className="size-4" />
                                        </Link>
                                        {can_move_out &&
                                            tenant.occupant_id !== null && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        openMoveOut(
                                                            tenant.occupant_id as number,
                                                        )
                                                    }
                                                    aria-label={t(
                                                        'tenants.move_out_name',
                                                        { name: tenant.name },
                                                    )}
                                                    className="grid size-9 place-items-center rounded-full text-muted-foreground transition-colors hover:bg-status-danger-bg hover:text-status-danger-fg"
                                                >
                                                    <LogOut className="size-4" />
                                                </button>
                                            )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}

                {isAddOpen && (
                    <SimpleAddTenantSheet
                        open
                        onClose={closeAdd}
                        properties={properties}
                        currency={currency}
                    />
                )}

                {move_context && (
                    <SimpleMoveOutSheet
                        open
                        context={move_context}
                        onClose={closeMoveOut}
                    />
                )}

                {planTenant && (
                    <SimplePaymentPlanSheet
                        open
                        leaseId={planTenant.lease_id}
                        tenantName={planTenant.name}
                        unitName={planTenant.unit_name}
                        outstanding={planTenant.outstanding}
                        currency={planTenant.currency}
                        onClose={closePlan}
                    />
                )}
            </div>
        </>
    );
}
