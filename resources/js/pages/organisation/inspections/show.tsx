import { Head, router } from '@inertiajs/react';
import { Printer, Sparkles, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDeleteOverlay from '@/components/confirm-delete-overlay';
import { InspectionAcknowledgementSheet } from '@/components/inspection-acknowledgement-sheet';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useT } from '@/lib/i18n';
import {
    destroy as destroyInspection,
    report as reportRoute,
    reportPdf as reportPdfRoute,
    send as sendReportRoute,
} from '@/routes/tenant/inspections';
import { retry as retryDelivery } from '@/routes/tenant/inspections/deliveries';
import { update as updatePhotosRoute } from '@/routes/tenant/inspections/photos';
import { resend as resendRun } from '@/routes/tenant/inspections/runs';

type Area = { area: string; condition: string; issues: string };

type Branding = {
    display_name: string;
    address: string | null;
    phone: string | null;
    email: string | null;
    footer: string | null;
    logo_url: string | null;
};

type Delivery = {
    id: number;
    run_id: string | null;
    channel: string;
    address: string;
    status: string;
    error: string | null;
    attempts: number;
    sent_at: string | null;
};

type Props = {
    propertySlug: string;
    branding: Branding | null;
    deliveries: Delivery[];
    inspection: {
        id: number;
        title: string;
        unit_name: string | null;
        inspection_date: string | null;
        notes: string | null;
        ai_report: {
            overall_condition: string;
            areas: Area[];
            recommendations: string[];
        } | null;
        report_generated_at: string | null;
        acknowledged_at: string | null;
        acknowledged_by_name: string | null;
        acknowledgement_notes: string | null;
        photos: {
            id: number;
            url: string;
            name: string;
            caption: string | null;
            sort_order: number;
        }[];
    };
};

const conditionStyles: Record<string, string> = {
    excellent: 'bg-status-success-bg text-status-success-fg',
    good: 'bg-status-info-bg text-status-info-fg',
    fair: 'bg-status-warning-bg text-status-warning-fg',
    poor: 'bg-status-danger-bg text-status-danger-fg',
};

export default function InspectionShow({
    propertySlug,
    branding,
    deliveries,
    inspection,
}: Props) {
    const t = useT();
    const [isDeleteOpen, setIsDeleteOpen] = useState(false);
    const [ackOpen, setAckOpen] = useState(false);
    const deliveryRuns = Object.values(
        deliveries.reduce<Record<string, { run_id: string; rows: Delivery[] }>>(
            (groups, delivery) => {
                const key = delivery.run_id ?? 'legacy';
                groups[key] ??= { run_id: key, rows: [] };
                groups[key].rows.push(delivery);

                return groups;
            },
            {},
        ),
    );

    const generate = () =>
        router.post(
            reportRoute({ property: propertySlug, inspection: inspection.id })
                .url,
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Head title={inspection.title} />
            <div className="mx-auto max-w-4xl p-8 print:p-0">
                <div className="mb-6 flex flex-wrap items-center justify-end gap-2 print:hidden">
                    <div className="flex gap-2">
                        {!inspection.report_generated_at && (
                            <Button
                                onClick={generate}
                                data-test="generate-report-button"
                            >
                                <Sparkles className="size-4" />
                                Generate AI report
                            </Button>
                        )}
                        {inspection.report_generated_at && (
                            <>
                                <Button asChild variant="outline">
                                    <a
                                        href={
                                            reportPdfRoute({
                                                property: propertySlug,
                                                inspection: inspection.id,
                                            }).url
                                        }
                                    >
                                        Download PDF
                                    </a>
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            sendReportRoute({
                                                property: propertySlug,
                                                inspection: inspection.id,
                                            }).url,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {t('inspection.send')}
                                </Button>
                            </>
                        )}
                        <Button
                            variant="outline"
                            onClick={() => window.print()}
                        >
                            <Printer className="size-4" />
                            Print / PDF
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setAckOpen(true)}
                        >
                            {inspection.acknowledged_at
                                ? t('inspection.acknowledged_edit')
                                : t('inspection.acknowledge_button')}
                        </Button>
                        <Button
                            variant="ghost"
                            className="text-status-danger print:hidden"
                            onClick={() => setIsDeleteOpen(true)}
                        >
                            <Trash2 className="size-4" />
                            Delete
                        </Button>
                    </div>
                </div>

                <header className="mb-6 border-b pb-3">
                    {branding && (
                        <div className="mb-3">
                            {branding.logo_url && (
                                <img
                                    src={branding.logo_url}
                                    alt=""
                                    className="mb-2 h-12 w-auto object-contain"
                                />
                            )}
                            <p className="font-semibold">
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
                    )}
                    <h1 className="text-xl font-semibold capitalize">
                        {inspection.unit_name} inspection
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {inspection.inspection_date}
                    </p>
                    {inspection.notes && (
                        <p className="mt-2 text-sm">
                            Inspector notes: {inspection.notes}
                        </p>
                    )}
                </header>

                {inspection.photos.length > 0 && (
                    <section className="mb-6">
                        <h3 className="mb-2 text-sm font-semibold tracking-wide text-muted-foreground uppercase">
                            Photos
                        </h3>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 print:grid-cols-3">
                            {inspection.photos.map((photo) => (
                                <img
                                    key={photo.url}
                                    src={photo.url}
                                    alt={photo.name}
                                    className="aspect-video w-full rounded-md object-cover"
                                />
                            ))}
                        </div>
                    </section>
                )}

                {inspection.photos.length > 0 && (
                    <form
                        className="mb-6 space-y-3 rounded-xl border border-border p-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            const data = new FormData(event.currentTarget);
                            const photos: Record<
                                string,
                                { caption: string; sort_order: string }
                            > = {};

                            inspection.photos.forEach((photo) => {
                                photos[String(photo.id)] = {
                                    caption: String(
                                        data.get(`caption-${photo.id}`) ?? '',
                                    ),
                                    sort_order: String(
                                        data.get(`order-${photo.id}`) ?? '0',
                                    ),
                                };
                            });

                            router.put(
                                updatePhotosRoute({
                                    property: propertySlug,
                                    inspection: inspection.id,
                                }).url,
                                { photos },
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <p className="text-sm font-semibold">
                            {t('inspection.photo_details')}
                        </p>
                        {inspection.photos.map((photo) => (
                            <div
                                key={photo.id}
                                className="flex flex-wrap items-center gap-2"
                            >
                                <span className="min-w-40 flex-1 truncate text-xs text-muted-foreground">
                                    {photo.name}
                                </span>
                                <Input
                                    name={`caption-${photo.id}`}
                                    defaultValue={photo.caption ?? ''}
                                    placeholder={t('inspection.photo_caption')}
                                    maxLength={255}
                                    className="max-w-xs"
                                />
                                <Input
                                    name={`order-${photo.id}`}
                                    type="number"
                                    min="0"
                                    max="999"
                                    defaultValue={photo.sort_order}
                                    className="w-20"
                                />
                            </div>
                        ))}
                        <Button type="submit" size="sm" variant="outline">
                            {t('inspection.save_photo_details')}
                        </Button>
                    </form>
                )}

                {inspection.ai_report ? (
                    <section className="space-y-5">
                        <div>
                            <h3 className="text-sm font-semibold tracking-wide text-muted-foreground uppercase">
                                Overall condition
                            </h3>
                            <span
                                className={`mt-1 inline-block rounded px-2 py-0.5 text-sm font-medium capitalize ${
                                    conditionStyles[
                                        inspection.ai_report.overall_condition
                                    ] ?? ''
                                }`}
                            >
                                {inspection.ai_report.overall_condition}
                            </span>
                        </div>

                        <div>
                            <h3 className="mb-2 text-sm font-semibold tracking-wide text-muted-foreground uppercase">
                                Areas
                            </h3>
                            <div className="space-y-3">
                                {(inspection.ai_report.areas ?? []).map(
                                    (area, index) => (
                                        <div
                                            key={index}
                                            className="break-inside-avoid rounded-lg border border-input p-3"
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-medium capitalize">
                                                    {area.area}
                                                </span>
                                                <span
                                                    className={`rounded px-1.5 py-0.5 text-xs capitalize ${conditionStyles[area.condition] ?? ''}`}
                                                >
                                                    {area.condition}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {area.issues}
                                            </p>
                                        </div>
                                    ),
                                )}
                            </div>
                        </div>

                        {(inspection.ai_report.recommendations?.length ?? 0) >
                            0 && (
                            <div>
                                <h3 className="mb-2 text-sm font-semibold tracking-wide text-muted-foreground uppercase">
                                    Recommendations
                                </h3>
                                <ul className="list-disc space-y-1 pl-5 text-sm">
                                    {inspection.ai_report.recommendations.map(
                                        (recommendation, index) => (
                                            <li key={index}>
                                                {recommendation}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </div>
                        )}
                    </section>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        No AI report generated yet
                        {inspection.photos.length === 0
                            ? ' — add photos first.'
                            : '.'}
                    </p>
                )}

                <section className="mt-8 border-t pt-4 text-sm">
                    <h3 className="mb-2 text-sm font-semibold">
                        {t('inspection.acknowledgement')}
                    </h3>
                    {inspection.acknowledged_at ? (
                        <div>
                            <p className="font-medium">
                                {inspection.acknowledged_by_name}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {inspection.acknowledged_at}
                            </p>
                            {inspection.acknowledgement_notes && (
                                <p className="mt-1 text-sm">
                                    {inspection.acknowledgement_notes}
                                </p>
                            )}
                        </div>
                    ) : (
                        <p className="text-muted-foreground">
                            {t('inspection.not_acknowledged')}
                        </p>
                    )}
                </section>

                <section className="mt-6 print:hidden">
                    <h3 className="mb-2 text-sm font-semibold">
                        {t('inspection.deliveries')}
                    </h3>
                    {deliveries.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('inspection.no_deliveries')}
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {deliveryRuns.map((run) => {
                                const failed = run.rows.filter(
                                    (row) =>
                                        row.status === 'failed' ||
                                        row.status === 'skipped',
                                ).length;

                                return (
                                    <div
                                        key={run.run_id}
                                        className="overflow-hidden rounded-xl border border-border text-sm"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2 bg-muted/40 px-3 py-2">
                                            <span className="font-medium">
                                                #{run.run_id.slice(-6)} ·{' '}
                                                {run.rows.length}
                                            </span>
                                            {failed > 0 && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            resendRun({
                                                                property:
                                                                    propertySlug,
                                                                inspection:
                                                                    inspection.id,
                                                                run: run.run_id,
                                                            }).url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    {t('owner.resend_failed')}
                                                </Button>
                                            )}
                                        </div>
                                        <div className="divide-y divide-border">
                                            {run.rows.map((delivery) => (
                                                <div
                                                    key={delivery.id}
                                                    className="flex items-center gap-3 p-3"
                                                >
                                                    <div className="min-w-0 flex-1">
                                                        <p className="truncate font-medium">
                                                            {delivery.channel} ·{' '}
                                                            {delivery.address}
                                                        </p>
                                                        <p className="truncate text-xs text-muted-foreground">
                                                            {t(
                                                                'statement.attempts',
                                                            )}
                                                            :{' '}
                                                            {delivery.attempts}
                                                            {delivery.sent_at
                                                                ? ` · ${delivery.sent_at}`
                                                                : ''}
                                                        </p>
                                                        {delivery.error && (
                                                            <p className="truncate text-xs text-status-danger-fg">
                                                                {delivery.error}
                                                            </p>
                                                        )}
                                                    </div>
                                                    <span>
                                                        {delivery.status}
                                                    </span>
                                                    {delivery.status !==
                                                        'sent' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.post(
                                                                    retryDelivery(
                                                                        {
                                                                            property:
                                                                                propertySlug,
                                                                            inspection:
                                                                                inspection.id,
                                                                            delivery:
                                                                                delivery.id,
                                                                        },
                                                                    ).url,
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'statement.retry',
                                                            )}
                                                        </Button>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>

                {branding?.footer && (
                    <p className="mt-8 border-t pt-3 text-xs text-muted-foreground">
                        {branding.footer}
                    </p>
                )}
            </div>

            <InspectionAcknowledgementSheet
                open={ackOpen}
                onClose={() => setAckOpen(false)}
                propertySlug={propertySlug}
                inspection={inspection}
            />

            <ConfirmDeleteOverlay
                requirePassword={false}
                open={isDeleteOpen}
                onOpenChange={setIsDeleteOpen}
                action={
                    destroyInspection({
                        property: propertySlug,
                        inspection: inspection.id,
                    }).url
                }
                title={`Delete “${inspection.title}”?`}
                description="The inspection, its photos and any generated report are removed. Confirm with your password — this cannot be undone."
            />
        </>
    );
}
