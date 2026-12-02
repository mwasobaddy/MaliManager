import { Head, Link, router } from '@inertiajs/react';
import { Building2, Search, UserRound, Users } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format-money';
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
};

type Props = {
    organization: { id: number; name: string; slug: string };
    currency: string;
    search: string;
    tenants: TenantRow[];
    count: number;
};

export default function SimpleTenants({ search, tenants, count }: Props) {
    const [term, setTerm] = useState(search);

    function submit(event: FormEvent) {
        event.preventDefault();

        router.get(
            tenantsIndex().url,
            { search: term.trim() || undefined },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Tenants" />

            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Tenants
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {count === 0
                                ? 'Everyone who rents from you, across all houses.'
                                : `${count} active tenant${count === 1 ? '' : 's'} across your houses.`}
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={propertiesIndex()}>
                            <Building2 className="size-4" />
                            Houses
                        </Link>
                    </Button>
                </header>

                <form onSubmit={submit} className="flex gap-2">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={term}
                            onChange={(event) => setTerm(event.target.value)}
                            placeholder="Search name, phone, unit or house…"
                            aria-label="Search tenants"
                            className="pl-9"
                        />
                    </div>
                    <Button type="submit" variant="secondary">
                        Search
                    </Button>
                </form>

                {tenants.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                            <Users className="size-8 text-muted-foreground" />
                            <div>
                                <p className="font-medium">
                                    {search
                                        ? 'No tenant matches that search'
                                        : 'No tenants yet'}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {search
                                        ? 'Try a name, a phone number, a unit or a house.'
                                        : 'Open a house to add its first tenant.'}
                                </p>
                            </div>
                            <Button asChild>
                                <Link href={propertiesIndex()}>
                                    <Building2 className="size-4" />
                                    Choose a house
                                </Link>
                            </Button>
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
                                <Link
                                    key={tenant.lease_id}
                                    href={href}
                                    prefetch
                                    className="flex items-center gap-3 p-4 transition-colors hover:bg-muted/50"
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
                                    </div>
                                    <p
                                        className={
                                            tenant.overdue
                                                ? 'shrink-0 text-sm font-medium text-status-danger tabular-nums'
                                                : 'shrink-0 text-sm text-muted-foreground tabular-nums'
                                        }
                                    >
                                        {tenant.overdue
                                            ? formatMoney(
                                                  tenant.outstanding,
                                                  tenant.currency,
                                              )
                                            : 'Paid up'}
                                    </p>
                                </Link>
                            );
                        })}
                    </div>
                )}
            </div>
        </>
    );
}
