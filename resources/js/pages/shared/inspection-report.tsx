import { Head } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { useT } from '@/lib/i18n';

type Branding = {
    display_name: string;
    address: string | null;
    phone: string | null;
    email: string | null;
    footer: string | null;
    logo_url: string | null;
};

type Area = { area: string; condition: string; issues: string };

type Photo = {
    name: string;
    url: string;
    caption?: string | null;
    data_uri: string | null;
};

type Props = {
    branding: Branding | null;
    property: {
        id: number;
        name: string;
        address: string | null;
        city: string | null;
    } | null;
    inspection: {
        id: number;
        title: string;
        unit_name: string | null;
        inspection_date: string | null;
        notes: string | null;
        report_generated_at: string | null;
        report: {
            overall_condition: string;
            areas: Area[];
            recommendations: string[];
        } | null;
        inspector: string | null;
        tenant: string | null;
        acknowledged_at: string | null;
        acknowledged_by_name: string | null;
        acknowledgement_notes: string | null;
    };
    photos: Photo[];
    pdfUrl: string;
};

export default function SharedInspectionReport({
    branding,
    property,
    inspection,
    photos,
    pdfUrl,
}: Props) {
    const t = useT();
    const report = inspection.report;

    return (
        <>
            <Head title={`${inspection.title} — inspection report`} />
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
                            {branding?.logo_url && (
                                <img
                                    src={branding.logo_url}
                                    alt=""
                                    className="mb-2 h-12 w-auto object-contain"
                                />
                            )}
                            <p className="text-lg font-semibold">
                                {branding?.display_name ?? 'MaliManager'}
                            </p>
                            {branding?.address && (
                                <p className="text-xs text-muted-foreground">
                                    {branding.address}
                                </p>
                            )}
                            <p className="text-xs text-muted-foreground">
                                {[branding?.phone, branding?.email]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        <div className="text-right">
                            <p className="text-xs tracking-wide text-muted-foreground uppercase">
                                Property inspection
                            </p>
                            <h1 className="mt-1 text-2xl font-semibold">
                                {inspection.title}
                            </h1>
                            <p className="mt-1 text-sm">{property?.name}</p>
                            <p className="text-xs text-muted-foreground">
                                {[property?.address, property?.city]
                                    .filter(Boolean)
                                    .join(', ')}
                            </p>
                        </div>
                    </header>

                    <div className="mb-4 grid gap-2 text-sm sm:grid-cols-2">
                        <p>
                            <span className="text-muted-foreground">
                                {t('owner.unit')}:{' '}
                            </span>
                            {inspection.unit_name ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                {t('inspection.date')}:{' '}
                            </span>
                            {inspection.inspection_date ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                {t('inspection.inspector')}:{' '}
                            </span>
                            {inspection.inspector ?? '—'}
                        </p>
                        <p>
                            <span className="text-muted-foreground">
                                {t('inspection.tenant')}:{' '}
                            </span>
                            {inspection.tenant ?? '—'}
                        </p>
                    </div>

                    {inspection.notes && (
                        <section className="mb-5">
                            <h2 className="mb-1 text-sm font-semibold">
                                {t('inspection.notes')}
                            </h2>
                            <p className="text-sm">{inspection.notes}</p>
                        </section>
                    )}

                    <section className="mb-5">
                        <h2 className="mb-1 text-sm font-semibold">
                            {t('inspection.overall_condition')}
                        </h2>
                        <p className="text-sm capitalize">
                            {report?.overall_condition ?? '—'}
                        </p>
                    </section>

                    <section className="mb-5">
                        <h2 className="mb-1 text-sm font-semibold">
                            {t('inspection.areas')}
                        </h2>
                        <div className="divide-y divide-border rounded-lg border border-border text-sm">
                            {(report?.areas ?? []).map((area) => (
                                <div
                                    key={`${area.area}-${area.condition}`}
                                    className="grid grid-cols-[1fr_auto] gap-2 px-3 py-2"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {area.area}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {area.issues}
                                        </p>
                                    </div>
                                    <span className="capitalize">
                                        {area.condition}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </section>

                    <section className="mb-5">
                        <h2 className="mb-1 text-sm font-semibold">
                            {t('inspection.recommendations')}
                        </h2>
                        <ul className="list-disc space-y-1 pl-5 text-sm">
                            {(report?.recommendations ?? []).map(
                                (recommendation, index) => (
                                    <li key={index}>{recommendation}</li>
                                ),
                            )}
                        </ul>
                    </section>

                    {photos.length > 0 && (
                        <section className="mb-5">
                            <h2 className="mb-2 text-sm font-semibold">
                                {t('inspection.photos')}
                            </h2>
                            <div className="grid grid-cols-2 gap-3">
                                {photos.map((photo) => (
                                    <figure key={photo.url}>
                                        <img
                                            src={photo.url}
                                            alt={photo.name}
                                            className="aspect-video w-full rounded-md object-cover"
                                        />
                                        <figcaption className="mt-1 text-xs text-muted-foreground">
                                            {photo.caption || photo.name}
                                        </figcaption>
                                    </figure>
                                ))}
                            </div>
                        </section>
                    )}

                    <section className="mt-6 border-t border-border pt-4 text-sm">
                        <h2 className="mb-2 text-sm font-semibold">
                            {t('inspection.acknowledgement')}
                        </h2>
                        {inspection.acknowledged_by_name ? (
                            <div>
                                <p className="font-medium">
                                    {inspection.acknowledged_by_name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {inspection.acknowledged_at ?? '—'}
                                </p>
                                {inspection.acknowledgement_notes && (
                                    <p className="mt-1">
                                        {inspection.acknowledgement_notes}
                                    </p>
                                )}
                            </div>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <p>
                                    {t('inspection.signature')}
                                    <span className="mt-4 block border-b border-border" />
                                </p>
                                <p>
                                    {t('inspection.date')}
                                    <span className="mt-4 block border-b border-border" />
                                </p>
                            </div>
                        )}
                    </section>

                    {branding?.footer && (
                        <p className="mt-8 border-t border-border pt-3 text-xs text-muted-foreground">
                            {branding.footer}
                        </p>
                    )}
                </article>
            </div>
        </>
    );
}
