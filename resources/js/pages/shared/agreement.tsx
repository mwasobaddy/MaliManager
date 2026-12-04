import { Head } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';

type Props = {
    agreementHtml: string;
    tenantName: string;
    propertyName: string | null;
    unitName: string | null;
    organizationName: string | null;
    startsAt: string | null;
    endsAt: string | null;
    pdfUrl: string;
};

export default function SharedAgreement({
    agreementHtml,
    tenantName,
    propertyName,
    unitName,
    organizationName,
    startsAt,
    endsAt,
    pdfUrl,
}: Props) {
    return (
        <>
            <Head title={`Lease agreement — ${tenantName}`} />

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
                        Print / Save as PDF
                    </button>
                </div>

                <article className="mx-auto max-w-3xl bg-white p-6 text-foreground shadow-sm sm:p-10 print:max-w-none print:p-0 print:shadow-none">
                    <header className="mb-8 border-b border-border pb-4">
                        <p className="text-xs tracking-wide text-muted-foreground uppercase">
                            {organizationName ?? 'MaliManager'}
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold">
                            Lease agreement
                        </h1>
                        <dl className="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-muted-foreground">
                                    Tenant
                                </dt>
                                <dd className="font-medium">{tenantName}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Property
                                </dt>
                                <dd className="font-medium">
                                    {propertyName ?? '—'}
                                    {unitName ? ` · ${unitName}` : ''}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Starts
                                </dt>
                                <dd className="font-medium">
                                    {startsAt ?? '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">Ends</dt>
                                <dd className="font-medium">
                                    {endsAt ?? 'Open-ended'}
                                </dd>
                            </div>
                        </dl>
                    </header>

                    <div
                        className="prose prose-sm max-w-none text-foreground print:text-black"
                        dangerouslySetInnerHTML={{ __html: agreementHtml }}
                    />
                </article>
            </div>
        </>
    );
}
