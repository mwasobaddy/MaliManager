import { Head } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';

type Branding = {
    display_name: string;
    address: string | null;
    phone: string | null;
    email: string | null;
    footer: string | null;
    logo_url: string | null;
};

type TenantRow = {
    name: string;
    unit: string | null;
    rent_due: string;
    paid: string;
    outstanding: string;
};

type Section = {
    currency: string;
    rent_collected: string;
    utility_collected: string;
    fee_collected: string;
    collected: string;
    expenses: string;
    net: string;
    outstanding: string;
    expense_categories: Record<string, string>;
    tenants: TenantRow[];
};

type Props = {
    property: {
        id: number;
        name: string;
        address: string | null;
        city: string | null;
    };
    organization: { id: number; name: string; slug: string };
    month_label: string;
    branding: Branding;
    occupancy: { units: number; occupied: number; rate: number };
    sections: Section[];
    frozen: boolean;
    pdfUrl: string;
};

export default function SharedOwnerStatement({
    property,
    organization,
    month_label,
    branding,
    occupancy,
    sections,
    frozen,
    pdfUrl,
}: Props) {
    const t = useT();

    return (
        <>
            <Head title={`${month_label} owner statement — ${property.name}`} />
            <div className="min-h-screen bg-muted/40 print:bg-white">
                <div className="mx-auto flex max-w-3xl justify-end gap-2 px-4 py-4 print:hidden">
                    <a
                        href={pdfUrl}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-2 rounded-md border border-border px-4 py-2 text-sm font-medium hover:bg-muted"
                    >
                        <Download className="size-4" />
                        Download PDF
                    </a>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                    >
                        <Printer className="size-4" />
                        Print
                    </button>
                </div>

                <article className="mx-auto max-w-3xl bg-white p-6 text-foreground shadow-sm sm:p-10 print:max-w-none print:p-0 print:shadow-none">
                    <header className="mb-6 flex flex-wrap items-start justify-between gap-4 border-b border-border pb-4">
                        <div>
                            {branding.logo_url && (
                                <img
                                    src={branding.logo_url}
                                    alt=""
                                    className="mb-2 h-12 w-auto object-contain"
                                />
                            )}
                            <p className="text-lg font-semibold">
                                {branding.display_name}
                            </p>
                            {branding.address && (
                                <p className="text-xs text-muted-foreground">
                                    {branding.address}
                                </p>
                            )}
                            <p className="text-xs text-muted-foreground">
                                {[branding.phone, branding.email]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        <div className="text-right">
                            <p className="text-xs tracking-wide text-muted-foreground uppercase">
                                Owner statement
                            </p>
                            <h1 className="mt-1 text-2xl font-semibold">
                                {month_label}
                            </h1>
                            <p className="mt-1 text-sm">{property.name}</p>
                            <p className="text-xs text-muted-foreground">
                                {[property.address, property.city]
                                    .filter(Boolean)
                                    .join(', ') || organization.name}
                            </p>
                        </div>
                    </header>

                    {frozen && (
                        <p className="mb-4 rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                            {t('statement.period_closed_note')}
                        </p>
                    )}

                    <p className="mb-4 text-xs text-muted-foreground">
                        {t('owner.occupancy')}:{' '}
                        {t('owner.occupied', {
                            occupied: occupancy.occupied,
                            units: occupancy.units,
                        })}{' '}
                        · {occupancy.rate}%
                    </p>

                    {sections.map((section) => (
                        <section key={section.currency} className="mb-6">
                            <div className="grid gap-3 sm:grid-cols-4">
                                <div className="rounded-lg bg-muted/50 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        {t('owner.collected')}
                                    </p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {formatMoney(
                                            section.collected,
                                            section.currency,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/50 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        {t('owner.expenses')}
                                    </p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {formatMoney(
                                            section.expenses,
                                            section.currency,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/50 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        {t('owner.net')}
                                    </p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {formatMoney(
                                            section.net,
                                            section.currency,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/50 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        {t('owner.outstanding')}
                                    </p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {formatMoney(
                                            section.outstanding,
                                            section.currency,
                                        )}
                                    </p>
                                </div>
                            </div>

                            <h2 className="mt-5 mb-2 text-sm font-semibold">
                                {t('owner.collected')}
                            </h2>
                            <div className="divide-y divide-border rounded-lg border border-border text-sm">
                                <div className="flex justify-between gap-3 px-3 py-2">
                                    <span>{t('owner.rent')}</span>
                                    <span className="tabular-nums">
                                        {formatMoney(
                                            section.rent_collected,
                                            section.currency,
                                        )}
                                    </span>
                                </div>
                                <div className="flex justify-between gap-3 px-3 py-2">
                                    <span>{t('owner.utility')}</span>
                                    <span className="tabular-nums">
                                        {formatMoney(
                                            section.utility_collected,
                                            section.currency,
                                        )}
                                    </span>
                                </div>
                                <div className="flex justify-between gap-3 px-3 py-2">
                                    <span>{t('owner.fees')}</span>
                                    <span className="tabular-nums">
                                        {formatMoney(
                                            section.fee_collected,
                                            section.currency,
                                        )}
                                    </span>
                                </div>
                            </div>

                            {Object.keys(section.expense_categories).length >
                                0 && (
                                <>
                                    <h2 className="mt-5 mb-2 text-sm font-semibold">
                                        {t('owner.expense_breakdown')}
                                    </h2>
                                    <div className="divide-y divide-border rounded-lg border border-border text-sm">
                                        {Object.entries(
                                            section.expense_categories,
                                        ).map(([category, amount]) => (
                                            <div
                                                key={category}
                                                className="flex justify-between gap-3 px-3 py-2"
                                            >
                                                <span className="capitalize">
                                                    {category}
                                                </span>
                                                <span className="tabular-nums">
                                                    {formatMoney(
                                                        amount,
                                                        section.currency,
                                                    )}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </>
                            )}

                            <h2 className="mt-5 mb-2 text-sm font-semibold">
                                {t('owner.tenants')}
                            </h2>
                            {section.tenants.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    —
                                </p>
                            ) : (
                                <div className="divide-y divide-border rounded-lg border border-border text-sm">
                                    <div className="grid grid-cols-[1fr_auto_auto_auto] gap-2 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground">
                                        <span>{t('owner.tenant')}</span>
                                        <span>{t('owner.rent_due')}</span>
                                        <span>{t('owner.paid')}</span>
                                        <span>{t('owner.outstanding')}</span>
                                    </div>
                                    {section.tenants.map((tenant, index) => (
                                        <div
                                            key={`${tenant.name}-${index}`}
                                            className="grid grid-cols-[1fr_auto_auto_auto] gap-2 px-3 py-2"
                                        >
                                            <span className="truncate">
                                                {tenant.name}
                                                {tenant.unit
                                                    ? ` · ${tenant.unit}`
                                                    : ''}
                                            </span>
                                            <span className="tabular-nums">
                                                {formatMoney(
                                                    tenant.rent_due,
                                                    section.currency,
                                                )}
                                            </span>
                                            <span className="text-status-success-fg tabular-nums">
                                                {formatMoney(
                                                    tenant.paid,
                                                    section.currency,
                                                )}
                                            </span>
                                            <span className="tabular-nums">
                                                {formatMoney(
                                                    tenant.outstanding,
                                                    section.currency,
                                                )}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </section>
                    ))}

                    {branding.footer && (
                        <p className="mt-8 border-t border-border pt-3 text-xs text-muted-foreground">
                            {branding.footer}
                        </p>
                    )}
                </article>
            </div>
        </>
    );
}
