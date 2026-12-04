import { Head } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';

type Payment = {
    amount: string;
    currency: string;
    paid_on: string | null;
    method: string;
    reference: string | null;
};

type Plan = {
    total_amount: string;
    paid_amount: string;
    remaining: string;
    installments_count: number;
    paid_count: number;
    next_due: string | null;
    next_amount: string | null;
};

type Branding = {
    display_name: string;
    address: string | null;
    phone: string | null;
    email: string | null;
    footer: string | null;
    logo_url: string | null;
};

type Props = {
    branding: Branding;
    tenant_name: string;
    property_name: string | null;
    unit_name: string | null;
    month_label: string;
    currency: string;
    rent: string;
    fixed_charges: string;
    one_time_charges: Array<{ name: string; amount: string; date: string }>;
    charges_total: string;
    payments: Payment[];
    paid_total: string;
    balance_now: string;
    credit: string;
    opening_balance: string;
    opening_credit: string;
    closing_balance: string;
    closing_credit: string;
    periods: Array<{
        due_date: string;
        expected: string;
        paid: string;
        remaining: string;
        status: string;
    }>;
    plan: Plan | null;
    frozen: boolean;
    pdfUrl: string;
};

export default function SharedStatement({
    branding,
    tenant_name,
    property_name,
    unit_name,
    month_label,
    currency,
    rent,
    fixed_charges,
    one_time_charges,
    charges_total,
    payments,
    paid_total,
    opening_balance,
    opening_credit,
    closing_balance,
    closing_credit,
    periods,
    plan,
    frozen,
    pdfUrl,
}: Props) {
    const t = useT();

    return (
        <>
            <Head title={`${month_label} statement — ${tenant_name}`} />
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
                                Tenant statement
                            </p>
                            <h1 className="mt-1 text-2xl font-semibold">
                                {month_label}
                            </h1>
                            <p className="mt-2 text-sm">
                                <span className="font-medium">
                                    {tenant_name}
                                </span>
                                {' · '}
                                {property_name ?? '—'}
                                {unit_name ? ` · ${unit_name}` : ''}
                            </p>
                        </div>
                    </header>

                    {frozen && (
                        <p className="mb-4 rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
                            {t('statement.period_closed_note')}
                        </p>
                    )}

                    <div className="grid gap-3 sm:grid-cols-4">
                        <div className="rounded-lg bg-muted/50 p-3">
                            <p className="text-xs text-muted-foreground">
                                {t('statement.opening')}
                            </p>
                            <p className="mt-1 text-lg font-semibold tabular-nums">
                                {formatMoney(opening_balance, currency)}
                            </p>
                            {Number(opening_credit) > 0 && (
                                <p className="mt-1 text-xs text-status-success-fg">
                                    Credit{' '}
                                    {formatMoney(opening_credit, currency)}
                                </p>
                            )}
                        </div>
                        <div className="rounded-lg bg-muted/50 p-3">
                            <p className="text-xs text-muted-foreground">
                                {t('statement.charges')}
                            </p>
                            <p className="mt-1 text-lg font-semibold tabular-nums">
                                {formatMoney(charges_total, currency)}
                            </p>
                        </div>
                        <div className="rounded-lg bg-muted/50 p-3">
                            <p className="text-xs text-muted-foreground">
                                {t('statement.paid')}
                            </p>
                            <p className="mt-1 text-lg font-semibold tabular-nums">
                                {formatMoney(paid_total, currency)}
                            </p>
                        </div>
                        <div className="rounded-lg bg-muted/50 p-3">
                            <p className="text-xs text-muted-foreground">
                                {t('statement.closing')}
                            </p>
                            <p className="mt-1 text-lg font-semibold tabular-nums">
                                {formatMoney(closing_balance, currency)}
                            </p>
                            {Number(closing_credit) > 0 && (
                                <p className="mt-1 text-xs text-status-success-fg">
                                    Credit{' '}
                                    {formatMoney(closing_credit, currency)}
                                </p>
                            )}
                        </div>
                    </div>

                    <h2 className="mt-6 mb-2 text-sm font-semibold">
                        {t('statement.charges')}
                    </h2>
                    <div className="divide-y divide-border rounded-lg border border-border text-sm">
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <span>{t('statement.rent')}</span>
                            <span className="tabular-nums">
                                {formatMoney(rent, currency)}
                            </span>
                        </div>
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <span>{t('statement.fixed')}</span>
                            <span className="tabular-nums">
                                {formatMoney(fixed_charges, currency)}
                            </span>
                        </div>
                        {one_time_charges.map((charge) => (
                            <div
                                key={`${charge.name}-${charge.date}`}
                                className="flex justify-between gap-3 px-3 py-2"
                            >
                                <span>
                                    {charge.name}{' '}
                                    <span className="text-xs text-muted-foreground">
                                        {charge.date}
                                    </span>
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(charge.amount, currency)}
                                </span>
                            </div>
                        ))}
                    </div>

                    <h2 className="mt-6 mb-2 text-sm font-semibold">
                        {t('statement.payments')}
                    </h2>
                    {payments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No payments this month.
                        </p>
                    ) : (
                        <div className="divide-y divide-border rounded-lg border border-border text-sm">
                            {payments.map((payment, index) => (
                                <div
                                    key={`${payment.paid_on}-${index}`}
                                    className="flex justify-between gap-3 px-3 py-2"
                                >
                                    <span>
                                        {payment.paid_on} · {payment.method}
                                        {payment.reference
                                            ? ` · ${payment.reference}`
                                            : ''}
                                    </span>
                                    <span className="tabular-nums">
                                        {formatMoney(
                                            payment.amount,
                                            payment.currency,
                                        )}
                                    </span>
                                </div>
                            ))}
                        </div>
                    )}

                    {periods.length > 0 && (
                        <>
                            <h2 className="mt-6 mb-2 text-sm font-semibold">
                                {t('statement.periods')}
                            </h2>
                            <div className="divide-y divide-border rounded-lg border border-border text-sm">
                                <div className="grid grid-cols-[1fr_auto_auto_auto] gap-2 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground">
                                    <span>{t('statement.due')}</span>
                                    <span>{t('statement.expected')}</span>
                                    <span>{t('statement.paid')}</span>
                                    <span>{t('statement.remaining')}</span>
                                </div>
                                {periods.map((period) => (
                                    <div
                                        key={period.due_date}
                                        className="grid grid-cols-[1fr_auto_auto_auto] gap-2 px-3 py-2"
                                    >
                                        <span className="whitespace-nowrap">
                                            {period.due_date}
                                        </span>
                                        <span className="tabular-nums">
                                            {formatMoney(
                                                period.expected,
                                                currency,
                                            )}
                                        </span>
                                        <span className="text-status-success-fg tabular-nums">
                                            {formatMoney(period.paid, currency)}
                                        </span>
                                        <span className="tabular-nums">
                                            {formatMoney(
                                                period.remaining,
                                                currency,
                                            )}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </>
                    )}

                    {plan && (
                        <div className="mt-6 rounded-lg border border-border p-3 text-sm">
                            <p className="font-medium">
                                {t('statement.plan')}: {plan.paid_count}/
                                {plan.installments_count}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {plan.next_due && plan.next_amount
                                    ? t('statement.next', {
                                          amount: formatMoney(
                                              plan.next_amount,
                                              currency,
                                          ),
                                          date: plan.next_due,
                                      })
                                    : t('statement.plan_complete')}
                            </p>
                        </div>
                    )}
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
