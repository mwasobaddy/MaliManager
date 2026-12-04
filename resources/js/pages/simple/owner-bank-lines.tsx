import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, RefreshCw, Upload } from 'lucide-react';
import type { ChangeEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useT } from '@/lib/i18n';
import { index as ownerStatementsIndex } from '@/routes/tenant/owner-statements';
import {
    bankImports,
    bankLines,
} from '@/routes/tenant/owner-statements/payouts';
import {
    ignore,
    importMethod,
    match,
    rematch,
    unmatch,
} from '@/routes/tenant/owner-statements/payouts/bank-lines';

type LineRow = {
    id: number;
    source: string;
    statement_date: string;
    description: string | null;
    reference: string | null;
    amount: string;
    currency: string;
    status: string;
    match_score: number;
    payout_reference: string | null;
};

type PayoutOption = {
    id: number;
    reference: string | null;
    amount: string;
    currency: string;
    paid_on: string | null;
};

type ImportSummary = {
    id: number;
    imported: number;
    matched: number;
    unmatched: number;
    skipped: number;
    errors: number;
    errors_url: string;
};

type Props = {
    status: string;
    lines: LineRow[];
    payouts: PayoutOption[];
    import_summary: ImportSummary | null;
};

export default function OwnerBankLines({
    status,
    lines,
    payouts,
    import_summary,
}: Props) {
    const t = useT();
    const form = useForm<{ file: File | null }>({ file: null });

    function upload(event: ChangeEvent<HTMLInputElement>) {
        form.setData('file', event.target.files?.[0] ?? null);
    }

    function submit() {
        form.post(importMethod().url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <>
            <Head title={t('owner.bank_lines_title')} />
            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <Button asChild variant="ghost" size="sm" className="-ml-2">
                    <Link href={ownerStatementsIndex()}>
                        <ArrowLeft className="size-4" />
                        {t('owner.title')}
                    </Link>
                </Button>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {t('owner.bank_lines_title')}
                    </h1>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            router.post(
                                rematch().url,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <RefreshCw className="size-4" />
                        {t('owner.bank_rematch')}
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={bankImports().url}>
                            {t('owner.imports_button')}
                        </Link>
                    </Button>
                </div>
                <div className="flex flex-wrap gap-2 text-sm">
                    {['', 'matched', 'unmatched', 'ignored'].map((value) => (
                        <Button
                            key={value || 'all'}
                            asChild
                            size="sm"
                            variant={status === value ? 'default' : 'outline'}
                        >
                            <Link
                                href={
                                    bankLines({ query: { status: value } }).url
                                }
                            >
                                {value || t('owner.bank_all')}
                            </Link>
                        </Button>
                    ))}
                </div>
                {import_summary && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-card p-3 text-sm">
                        <span>
                            {t('owner.history_imported')}:{' '}
                            {import_summary.imported} ·{' '}
                            {t('owner.bank_matched')}: {import_summary.matched}{' '}
                            · {t('owner.bank_unmatched')}:{' '}
                            {import_summary.unmatched} ·{' '}
                            {t('owner.history_skipped')}:{' '}
                            {import_summary.skipped}
                        </span>
                        {import_summary.errors > 0 && (
                            <Button asChild size="sm" variant="outline">
                                <a href={import_summary.errors_url}>
                                    {t('owner.history_errors')}
                                </a>
                            </Button>
                        )}
                    </div>
                )}

                <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                    <div className="grid grid-cols-[1fr_auto_auto_auto_auto] gap-2 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground">
                        <span>{t('owner.bank_line')}</span>
                        <span>{t('owner.payout_amount')}</span>
                        <span>{t('owner.bank_score')}</span>
                        <span>{t('owner.payout_status')}</span>
                        <span>{t('owner.bank_action')}</span>
                    </div>
                    {lines.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            {t('owner.bank_empty')}
                        </p>
                    ) : (
                        lines.map((line) => (
                            <div
                                key={line.id}
                                className="grid grid-cols-[1fr_auto_auto_auto_auto] items-center gap-2 border-t border-border px-3 py-2 text-sm"
                            >
                                <div className="min-w-0">
                                    <p className="truncate font-medium">
                                        {line.reference ??
                                            line.description ??
                                            '—'}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {line.statement_date} · {line.source}
                                        {line.payout_reference
                                            ? ` · ${line.payout_reference}`
                                            : ''}
                                    </p>
                                </div>
                                <span className="tabular-nums">
                                    {line.amount} {line.currency}
                                </span>
                                <span>{line.match_score}</span>
                                <span>{line.status}</span>
                                <span className="flex flex-wrap items-center gap-1">
                                    {line.status === 'unmatched' && (
                                        <>
                                            <select
                                                defaultValue=""
                                                onChange={(event) => {
                                                    if (event.target.value) {
                                                        router.post(
                                                            match(line.id).url,
                                                            {
                                                                payout_id:
                                                                    event.target
                                                                        .value,
                                                            },
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }
                                                }}
                                                className="h-8 rounded-md border border-input bg-transparent px-1 text-xs"
                                            >
                                                <option value="">
                                                    {t('owner.bank_match')}
                                                </option>
                                                {payouts
                                                    .filter(
                                                        (payout) =>
                                                            payout.currency ===
                                                            line.currency,
                                                    )
                                                    .map((payout) => (
                                                        <option
                                                            key={payout.id}
                                                            value={payout.id}
                                                        >
                                                            {payout.amount}{' '}
                                                            {payout.currency}{' '}
                                                            {payout.reference ??
                                                                payout.paid_on}
                                                        </option>
                                                    ))}
                                            </select>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.post(
                                                        ignore(line.id).url,
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {t('owner.bank_ignore')}
                                            </Button>
                                        </>
                                    )}
                                    {line.status === 'matched' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.post(
                                                    unmatch(line.id).url,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t('owner.bank_unmatch')}
                                        </Button>
                                    )}
                                </span>
                            </div>
                        ))
                    )}
                </div>
                <Card>
                    <CardContent className="space-y-3 pt-6">
                        <h2 className="text-sm font-semibold">
                            {t('owner.bank_import')}
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            {t('owner.bank_import_hint')}
                        </p>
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
