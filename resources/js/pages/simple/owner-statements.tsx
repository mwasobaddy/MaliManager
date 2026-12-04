import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Paintbrush } from 'lucide-react';
import { ShareDocumentButton } from '@/components/share-document-button';
import { StatementLetterheadSheet } from '@/components/statement-letterhead-sheet';
import type { BrandingOptions } from '@/components/statement-letterhead-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { index as ownerStatementsIndex } from '@/routes/tenant/owner-statements';
import { index as statementsIndex } from '@/routes/tenant/statements';

type Section = {
    currency: string;
    rent_collected: string;
    utility_collected: string;
    fee_collected: string;
    collected: string;
    expenses: string;
    net: string;
    outstanding: string;
};

type OwnerStatement = {
    property: {
        id: number;
        name: string;
        address: string | null;
        city: string | null;
    };
    occupancy: { units: number; occupied: number; rate: number };
    sections: Section[];
    frozen: boolean;
    share_url: string;
    pdf_url: string;
    revoke_url: string;
};

type Props = {
    period: { year: number; month: number; label: string };
    statements: OwnerStatement[];
    branding: BrandingOptions;
    can_manage_branding: boolean;
    can_manage_organization_branding: boolean;
};

export default function SimpleOwnerStatements({
    period,
    statements,
    branding,
    can_manage_branding,
    can_manage_organization_branding,
}: Props) {
    const t = useT();
    const { query, setOverlayParam } = useOverlayParam();
    const letterheadOpen = query.get('brand') === '1';

    function moveMonth(offset: number) {
        const date = new Date(period.year, period.month - 1 + offset, 1);
        router.get(
            ownerStatementsIndex().url,
            { year: date.getFullYear(), month: date.getMonth() + 1 },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t('owner.title')} />

            <div className="mx-auto w-full max-w-5xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={statementsIndex()}>
                            <ArrowLeft className="size-4" />
                            {t('statement.title')}
                        </Link>
                    </Button>
                    <div className="mt-2 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {t('owner.title')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('owner.subtitle')}
                            </p>
                        </div>
                        {can_manage_branding && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    setOverlayParam('brand', '1', {
                                        replace: true,
                                    })
                                }
                            >
                                <Paintbrush className="size-4" />
                                {t('branding.button')}
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label={t('home.previous_month')}
                        onClick={() => moveMonth(-1)}
                    >
                        <ChevronLeft className="size-4" />
                    </Button>
                    <span className="min-w-32 text-center text-sm font-semibold">
                        {period.label}
                    </span>
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label={t('home.next_month')}
                        onClick={() => moveMonth(1)}
                    >
                        <ChevronRight className="size-4" />
                    </Button>
                </div>

                {statements.length === 0 ? (
                    <Card>
                        <CardContent className="py-12 text-center text-sm text-muted-foreground">
                            {t('owner.no_statements')}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {statements.map((statement) => (
                            <Card key={statement.property.id}>
                                <CardContent className="space-y-4 pt-6">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold">
                                                {statement.property.name}
                                            </p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {[
                                                    statement.property.address,
                                                    statement.property.city,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ') || '—'}
                                            </p>
                                        </div>
                                        <ShareDocumentButton
                                            url={statement.share_url}
                                            pdfUrl={statement.pdf_url}
                                            revokeUrl={statement.revoke_url}
                                            label={`${t('owner.title')} · ${statement.property.name} · ${period.label}`}
                                        />
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        <Badge variant="neutral">
                                            {t('owner.occupancy')}
                                        </Badge>
                                        {statement.frozen && (
                                            <Badge variant="neutral">
                                                {t('statement.frozen')}
                                            </Badge>
                                        )}
                                        {t('owner.occupied', {
                                            occupied:
                                                statement.occupancy.occupied,
                                            units: statement.occupancy.units,
                                        })}
                                    </div>

                                    {statement.sections.map((section) => (
                                        <div
                                            key={section.currency}
                                            className="grid gap-3 sm:grid-cols-4"
                                        >
                                            <div className="rounded-lg bg-muted/50 p-3">
                                                <p className="text-xs text-muted-foreground">
                                                    {t('owner.collected')}
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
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
                                                <p className="mt-1 font-semibold tabular-nums">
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
                                                <p className="mt-1 font-semibold tabular-nums">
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
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {formatMoney(
                                                        section.outstanding,
                                                        section.currency,
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            {can_manage_branding && (
                <StatementLetterheadSheet
                    open={letterheadOpen}
                    onClose={() =>
                        setOverlayParam('brand', null, { replace: true })
                    }
                    branding={branding}
                    canManageOrganization={can_manage_organization_branding}
                />
            )}
        </>
    );
}
