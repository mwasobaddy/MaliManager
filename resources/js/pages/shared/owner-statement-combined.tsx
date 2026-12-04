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

type Section = {
    currency: string;
    rent_collected: string;
    utility_collected: string;
    fee_collected: string;
    collected: string;
    expenses: string;
    management_fee: string;
    distribution: string;
    outstanding: string;
};

type PropertyRow = {
    id: number;
    name: string;
    address: string | null;
    city: string | null;
    frozen: boolean;
    sections: Array<{
        currency: string;
        collected: string;
        expenses: string;
        management_fee: string;
        distribution: string;
        outstanding: string;
    }>;
};

type Props = {
    organization: { id: number; name: string; slug: string };
    month_label: string;
    branding: Branding;
    frozen: boolean;
    sections: Section[];
    properties: PropertyRow[];
    pdfUrl: string;
};

export default function SharedCombinedOwnerStatement({
    organization,
    month_label,
    branding,
    frozen,
    sections,
    properties,
    pdfUrl,
}: Props) {
    const t = useT();

    return (
        <>
            <Head title={`${month_label} combined owner statement`} />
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
                                {t('owner.combined')}
                            </p>
                            <h1 className="mt-1 text-2xl font-semibold">
                                {month_label}
                            </h1>
                            <p className="mt-1 text-sm">{organization.name}</p>
                        </div>
                    </header>

                    {frozen && (
                        <p className="mb-4 rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                            {t('statement.period_closed_note')}
                        </p>
                    )}

                    {sections.map((section) => (
                        <section key={section.currency} className="mb-6">
                            <div className="grid gap-3 sm:grid-cols-3">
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
                                        {t('owner.management_fee_amount')}
                                    </p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {formatMoney(
                                            section.management_fee,
                                            section.currency,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/50 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        {t('owner.distribution')}
                                    </p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {formatMoney(
                                            section.distribution,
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
                        </section>
                    ))}

                    <h2 className="mt-6 mb-2 text-sm font-semibold">
                        {t('owner.property_totals')}
                    </h2>
                    <div className="divide-y divide-border rounded-lg border border-border text-sm">
                        <div className="grid grid-cols-[1fr_auto_auto_auto] gap-2 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground">
                            <span>{t('owner.property')}</span>
                            <span>{t('owner.collected')}</span>
                            <span>{t('owner.distribution')}</span>
                            <span>{t('owner.outstanding')}</span>
                        </div>
                        {properties.map((property) =>
                            property.sections.map((section) => (
                                <div
                                    key={`${property.id}-${section.currency}`}
                                    className="grid grid-cols-[1fr_auto_auto_auto] gap-2 px-3 py-2"
                                >
                                    <span className="truncate">
                                        {property.name}
                                        {property.frozen ? ' · ' : ''}
                                        {property.frozen
                                            ? t('statement.frozen')
                                            : ''}
                                    </span>
                                    <span className="tabular-nums">
                                        {formatMoney(
                                            section.collected,
                                            section.currency,
                                        )}
                                    </span>
                                    <span className="tabular-nums">
                                        {formatMoney(
                                            section.distribution,
                                            section.currency,
                                        )}
                                    </span>
                                    <span className="tabular-nums">
                                        {formatMoney(
                                            section.outstanding,
                                            section.currency,
                                        )}
                                    </span>
                                </div>
                            )),
                        )}
                    </div>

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
