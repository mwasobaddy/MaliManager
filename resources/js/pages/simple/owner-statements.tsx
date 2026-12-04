import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Paintbrush,
    Send,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { OwnerRecipientsSheet } from '@/components/owner-recipients-sheet';
import type { OwnerRecipientOptions } from '@/components/owner-recipients-sheet';
import { ShareDocumentButton } from '@/components/share-document-button';
import { StatementLetterheadSheet } from '@/components/statement-letterhead-sheet';
import type { BrandingOptions } from '@/components/statement-letterhead-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatDateTime } from '@/lib/format-date';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import {
    index as ownerStatementsIndex,
    send as sendOwnerStatements,
    settings as ownerStatementSettings,
} from '@/routes/tenant/owner-statements';
import { retry as retryOwnerStatement } from '@/routes/tenant/owner-statements/deliveries';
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

type Delivery = {
    id: number;
    property_name: string;
    channel: string | null;
    address: string | null;
    run_id: string | null;
    status: string;
    error: string | null;
    attempts: number;
    sent_at: string | null;
    whatsapp_url: string | null;
};

type Props = {
    period: { year: number; month: number; label: string };
    statements: OwnerStatement[];
    branding: BrandingOptions;
    can_manage_branding: boolean;
    can_manage_organization_branding: boolean;
    can_send: boolean;
    deliveries: Delivery[];
    settings: { auto_send: boolean; send_day: number };
    recipients: OwnerRecipientOptions;
    can_manage_recipients: boolean;
};

export default function SimpleOwnerStatements({
    period,
    statements,
    branding,
    can_manage_branding,
    can_manage_organization_branding,
    can_send,
    deliveries,
    settings,
    recipients,
    can_manage_recipients,
}: Props) {
    const t = useT();
    const { query, setOverlayParam } = useOverlayParam();
    const letterheadOpen = query.get('brand') === '1';
    const recipientsOpen = query.get('recipients') === '1';
    const [autoSend, setAutoSend] = useState(settings.auto_send);
    const [sendDay, setSendDay] = useState(String(settings.send_day));

    function sendAll() {
        router.post(
            sendOwnerStatements().url,
            { year: period.year, month: period.month },
            { preserveScroll: true },
        );
    }

    function saveSchedule() {
        router.put(
            ownerStatementSettings().url,
            { auto_send: autoSend, send_day: Number(sendDay) },
            { preserveScroll: true },
        );
    }

    function statusVariant(status: string) {
        return status === 'sent'
            ? 'success'
            : status === 'failed'
              ? 'danger'
              : status === 'skipped'
                ? 'neutral'
                : 'warning';
    }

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
                        <div className="flex flex-wrap gap-2">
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
                            {can_manage_recipients && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        setOverlayParam('recipients', '1', {
                                            replace: true,
                                        })
                                    }
                                >
                                    <Users className="size-4" />
                                    {t('owner.recipients_button')}
                                </Button>
                            )}
                            {can_send && statements.length > 0 && (
                                <Button type="button" onClick={sendAll}>
                                    <Send className="size-4" />
                                    {t('owner.send_all')}
                                </Button>
                            )}
                        </div>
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

                {can_send && (
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            <h2 className="text-sm font-semibold">
                                {t('owner.schedule')}
                            </h2>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={autoSend}
                                    onChange={(event) =>
                                        setAutoSend(event.target.checked)
                                    }
                                    className="size-4 accent-primary"
                                />
                                {t('owner.auto_send')}
                            </label>
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="grid gap-1">
                                    <span className="text-xs text-muted-foreground">
                                        {t('owner.send_day')}
                                    </span>
                                    <select
                                        value={sendDay}
                                        onChange={(event) =>
                                            setSendDay(event.target.value)
                                        }
                                        className="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                                    >
                                        {Array.from(
                                            { length: 28 },
                                            (_, index) => index + 1,
                                        ).map((day) => (
                                            <option key={day} value={day}>
                                                {day}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={saveSchedule}
                                >
                                    {t('owner.save_schedule')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('owner.delivery_log')}
                    </h2>
                    {deliveries.length === 0 ? (
                        <Card>
                            <CardContent className="py-8 text-center text-sm text-muted-foreground">
                                {t('owner.no_deliveries')}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                            {deliveries.map((delivery) => (
                                <div
                                    key={delivery.id}
                                    className="flex items-center gap-3 p-3 text-sm"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {delivery.property_name}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {delivery.channel
                                                ? `${t('owner.channel')}: ${delivery.channel} · `
                                                : ''}
                                            {delivery.address ?? '—'} ·{' '}
                                            {t('statement.attempts')}:{' '}
                                            {delivery.attempts}
                                            {delivery.sent_at
                                                ? ` · ${formatDateTime(delivery.sent_at)}`
                                                : ''}
                                            {delivery.run_id
                                                ? ` · #${delivery.run_id.slice(-6)}`
                                                : ''}
                                        </p>
                                        {delivery.error && (
                                            <p className="truncate text-xs text-status-danger-fg">
                                                {delivery.error}
                                            </p>
                                        )}
                                        {delivery.whatsapp_url && (
                                            <a
                                                href={delivery.whatsapp_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="text-xs font-medium text-status-success-fg underline"
                                            >
                                                {t('owner.whatsapp')}
                                            </a>
                                        )}
                                    </div>
                                    <Badge
                                        variant={statusVariant(delivery.status)}
                                    >
                                        {t(
                                            `statement.delivery_status.${delivery.status}`,
                                        )}
                                    </Badge>
                                    {delivery.status !== 'sent' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    retryOwnerStatement(
                                                        delivery.id,
                                                    ).url,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t('statement.retry')}
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {can_manage_recipients && (
                <OwnerRecipientsSheet
                    open={recipientsOpen}
                    onClose={() =>
                        setOverlayParam('recipients', null, {
                            replace: true,
                        })
                    }
                    options={recipients}
                />
            )}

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
