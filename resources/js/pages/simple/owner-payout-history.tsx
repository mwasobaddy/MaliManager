import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, Upload } from 'lucide-react';
import type { ChangeEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { index as ownerStatementsIndex } from '@/routes/tenant/owner-statements';
import {
    bankLines,
    history,
    imports as payoutImports,
    importMethod as importPayouts,
    importTemplate,
} from '@/routes/tenant/owner-statements/payouts';
import { csv } from '@/routes/tenant/owner-statements/payouts/history';

type Row = {
    id: number;
    property: string;
    year: number;
    month: number;
    currency: string;
    amount: string;
    method: string;
    reference: string | null;
    status: string;
    paid_on: string | null;
    notes: string | null;
};

type Props = {
    filters: {
        year: number | null;
        month: number | null;
        property: number | null;
        currency: string | null;
        status: string | null;
    };
    payouts: Row[];
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
    import_summary: {
        id: number;
        imported: number;
        duplicates: number;
        skipped: number;
        errors: number;
        errors_url: string;
    } | null;
    properties: Array<{ id: number; name: string }>;
    currencies: string[];
};

export default function OwnerPayoutHistory({
    filters,
    payouts,
    pagination,
    import_summary,
    properties,
    currencies,
}: Props) {
    const t = useT();
    const form = useForm<{ file: File | null }>({ file: null });

    function apply(overrides: Record<string, string | number | null>) {
        router.get(
            history().url,
            {
                year: filters.year ?? '',
                month: filters.month ?? '',
                property: filters.property ?? '',
                currency: filters.currency ?? '',
                status: filters.status ?? '',
                ...overrides,
            },
            { preserveState: true, preserveScroll: true },
        );
    }

    function goPage(page: number) {
        router.get(
            history().url,
            {
                year: filters.year ?? '',
                month: filters.month ?? '',
                property: filters.property ?? '',
                currency: filters.currency ?? '',
                status: filters.status ?? '',
                page,
            },
            { preserveState: true, preserveScroll: true },
        );
    }

    function upload(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0] ?? null;
        form.setData('file', file);
    }

    function submit() {
        form.post(importPayouts().url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <>
            <Head title={t('owner.history_title')} />
            <div className="mx-auto w-full max-w-6xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={ownerStatementsIndex()}>
                            <ArrowLeft className="size-4" />
                            {t('owner.title')}
                        </Link>
                    </Button>
                    <div className="mt-2 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {t('owner.history_title')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('owner.history_subtitle')}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={payoutImports().url}>
                                    {t('owner.imports_button')}
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={bankLines().url}>
                                    {t('owner.bank_lines_button')}
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <a
                                    href={
                                        csv({
                                            query: {
                                                year: filters.year ?? '',
                                                month: filters.month ?? '',
                                                property:
                                                    filters.property ?? '',
                                                currency:
                                                    filters.currency ?? '',
                                                status: filters.status ?? '',
                                            },
                                        }).url
                                    }
                                >
                                    <Download className="size-4" />
                                    {t('owner.reconciliation_export')}
                                </a>
                            </Button>
                        </div>
                    </div>
                </div>

                <div className="flex flex-wrap items-end gap-2">
                    <select
                        value={filters.property ?? ''}
                        onChange={(event) =>
                            apply({ property: event.target.value })
                        }
                        className="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                    >
                        <option value="">
                            {t('owner.reconciliation_all_properties')}
                        </option>
                        {properties.map((property) => (
                            <option key={property.id} value={property.id}>
                                {property.name}
                            </option>
                        ))}
                    </select>
                    <select
                        value={filters.currency ?? ''}
                        onChange={(event) =>
                            apply({ currency: event.target.value })
                        }
                        className="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                    >
                        <option value="">
                            {t('owner.rule_all_currencies')}
                        </option>
                        {currencies.map((currency) => (
                            <option key={currency} value={currency}>
                                {currency}
                            </option>
                        ))}
                    </select>
                    <select
                        value={filters.status ?? ''}
                        onChange={(event) =>
                            apply({ status: event.target.value })
                        }
                        className="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                    >
                        <option value="">
                            {t('owner.history_all_statuses')}
                        </option>
                        {['paid', 'pending', 'cancelled'].map((status) => (
                            <option key={status} value={status}>
                                {status}
                            </option>
                        ))}
                    </select>
                    <Input
                        type="number"
                        placeholder={t('owner.history_year')}
                        value={filters.year ?? ''}
                        onChange={(event) =>
                            apply({ year: event.target.value })
                        }
                        className="h-9 w-24"
                    />
                    <Input
                        type="number"
                        min="1"
                        max="12"
                        placeholder={t('owner.history_month')}
                        value={filters.month ?? ''}
                        onChange={(event) =>
                            apply({ month: event.target.value })
                        }
                        className="h-9 w-20"
                    />
                </div>

                {import_summary && (
                    <Card>
                        <CardContent className="flex flex-wrap items-center justify-between gap-3 pt-6 text-sm">
                            <p>
                                {t('owner.history_imported')}:{' '}
                                {import_summary.imported} ·{' '}
                                {t('owner.history_duplicates')}:{' '}
                                {import_summary.duplicates} ·{' '}
                                {t('owner.history_skipped')}:{' '}
                                {import_summary.skipped}
                            </p>
                            {import_summary.errors > 0 && (
                                <Button asChild variant="outline" size="sm">
                                    <a href={import_summary.errors_url}>
                                        <Download className="size-4" />
                                        {t('owner.history_errors')}
                                    </a>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="overflow-hidden rounded-xl border border-border bg-card">
                    <div className="grid grid-cols-[1fr_auto_auto_auto_auto] gap-2 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground">
                        <span>{t('owner.property')}</span>
                        <span>{t('owner.history_period')}</span>
                        <span>{t('owner.payout_amount')}</span>
                        <span>{t('owner.payout_status')}</span>
                        <span>{t('owner.payout_reference')}</span>
                    </div>
                    {payouts.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            {t('owner.history_empty')}
                        </p>
                    ) : (
                        payouts.map((payout) => (
                            <div
                                key={payout.id}
                                className="grid grid-cols-[1fr_auto_auto_auto_auto] gap-2 border-t border-border px-3 py-2 text-sm"
                            >
                                <span className="truncate">
                                    {payout.property}
                                </span>
                                <span className="text-muted-foreground">
                                    {payout.year}-
                                    {String(payout.month).padStart(2, '0')}
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(
                                        payout.amount,
                                        payout.currency,
                                    )}
                                </span>
                                <span>{payout.status}</span>
                                <span className="truncate text-muted-foreground">
                                    {payout.reference ?? '—'}
                                </span>
                            </div>
                        ))
                    )}
                </div>

                <div className="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                    <span>
                        {t('owner.history_page', {
                            page: pagination.current_page,
                            pages: pagination.last_page,
                            total: pagination.total,
                        })}
                    </span>
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={pagination.current_page <= 1}
                            onClick={() => goPage(pagination.current_page - 1)}
                        >
                            {t('home.previous_month')}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={
                                pagination.current_page >= pagination.last_page
                            }
                            onClick={() => goPage(pagination.current_page + 1)}
                        >
                            {t('home.next_month')}
                        </Button>
                    </div>
                </div>

                <Card>
                    <CardContent className="space-y-3 pt-6">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="text-sm font-semibold">
                                    {t('owner.history_import')}
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    {t('owner.history_import_hint')}
                                </p>
                            </div>
                            <Button asChild variant="outline" size="sm">
                                <a href={importTemplate().url}>
                                    <Download className="size-4" />
                                    {t('owner.history_template')}
                                </a>
                            </Button>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Input
                                type="file"
                                accept=".csv,text/csv"
                                onChange={upload}
                                className="max-w-sm"
                            />
                            <Button
                                type="button"
                                onClick={submit}
                                disabled={
                                    form.processing || form.data.file === null
                                }
                            >
                                <Upload className="size-4" />
                                {t('owner.history_import_button')}
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
