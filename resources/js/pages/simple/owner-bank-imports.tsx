import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';
import { index as ownerStatementsIndex } from '@/routes/tenant/owner-statements';

type ImportRow = {
    id: number;
    created_at: string | null;
    imported: number;
    matched: number;
    unmatched: number;
    skipped: number;
    errors: number;
    errors_url: string;
};

type Props = { imports: ImportRow[] };

export default function OwnerBankImports({ imports }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('owner.bank_imports_title')} />
            <div className="mx-auto w-full max-w-4xl space-y-4 p-4 md:p-6">
                <Button asChild variant="ghost" size="sm" className="-ml-2">
                    <Link href={ownerStatementsIndex()}>
                        <ArrowLeft className="size-4" />
                        {t('owner.title')}
                    </Link>
                </Button>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {t('owner.bank_imports_title')}
                </h1>
                <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                    <div className="grid grid-cols-[1fr_auto_auto_auto_auto_auto] gap-2 bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground">
                        <span>{t('owner.imports_date')}</span>
                        <span>{t('owner.history_imported')}</span>
                        <span>{t('owner.bank_matched')}</span>
                        <span>{t('owner.bank_unmatched')}</span>
                        <span>{t('owner.history_skipped')}</span>
                        <span>{t('owner.imports_errors')}</span>
                    </div>
                    {imports.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            {t('owner.imports_empty')}
                        </p>
                    ) : (
                        imports.map((importRow) => (
                            <div
                                key={importRow.id}
                                className="grid grid-cols-[1fr_auto_auto_auto_auto_auto] items-center gap-2 border-t border-border px-3 py-2 text-sm"
                            >
                                <span className="truncate">
                                    {importRow.created_at ?? '—'}
                                </span>
                                <span>{importRow.imported}</span>
                                <span>{importRow.matched}</span>
                                <span>{importRow.unmatched}</span>
                                <span>{importRow.skipped}</span>
                                <span>
                                    {importRow.errors > 0 ? (
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a href={importRow.errors_url}>
                                                <Download className="size-4" />
                                                {importRow.errors}
                                            </a>
                                        </Button>
                                    ) : (
                                        '—'
                                    )}
                                </span>
                            </div>
                        ))
                    )}
                </div>
            </div>
        </>
    );
}
