import { Head, router } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useT } from '@/lib/i18n';
import { acknowledge } from '@/routes/searcher/inspections';

type InspectionRow = {
    id: number;
    title: string;
    property_name: string | null;
    unit_name: string | null;
    inspection_date: string | null;
    overall_condition: string | null;
    acknowledged_at: string | null;
    acknowledged_by_name: string | null;
    acknowledgement_notes: string | null;
};

type Props = { inspections: InspectionRow[] };

export default function TenantInspections({ inspections }: Props) {
    const t = useT();

    function submit(
        event: FormEvent<HTMLFormElement>,
        inspection: InspectionRow,
    ) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);

        router.post(
            acknowledge(inspection.id).url,
            {
                acknowledged_by_name: String(
                    data.get('acknowledged_by_name') ?? '',
                ),
                acknowledgement_notes: String(
                    data.get('acknowledgement_notes') ?? '',
                ),
            },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t('inspection.my_reports')} />
            <div className="space-y-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {t('inspection.my_reports')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t('inspection.my_reports_subtitle')}
                    </p>
                </div>

                {inspections.length === 0 ? (
                    <Card>
                        <CardContent className="py-10 text-center text-sm text-muted-foreground">
                            {t('inspection.no_reports')}
                        </CardContent>
                    </Card>
                ) : (
                    inspections.map((inspection) => (
                        <Card key={inspection.id}>
                            <CardContent className="space-y-3 pt-5">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p className="font-semibold">
                                            {inspection.title}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {[
                                                inspection.property_name,
                                                inspection.unit_name,
                                                inspection.inspection_date,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    <Badge variant="neutral">
                                        {inspection.overall_condition ?? '—'}
                                    </Badge>
                                </div>

                                {inspection.acknowledged_at ? (
                                    <div className="rounded-lg bg-muted/50 p-3 text-sm">
                                        <p className="font-medium">
                                            {t('inspection.acknowledged_by')}:{' '}
                                            {inspection.acknowledged_by_name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {inspection.acknowledged_at}
                                        </p>
                                        {inspection.acknowledgement_notes && (
                                            <p className="mt-1">
                                                {
                                                    inspection.acknowledgement_notes
                                                }
                                            </p>
                                        )}
                                    </div>
                                ) : (
                                    <form
                                        onSubmit={(event) =>
                                            submit(event, inspection)
                                        }
                                        className="space-y-2 rounded-lg border border-border p-3"
                                    >
                                        <p className="text-sm font-medium">
                                            {t('inspection.acknowledge_title')}
                                        </p>
                                        <Input
                                            name="acknowledged_by_name"
                                            placeholder={t(
                                                'inspection.acknowledged_by',
                                            )}
                                            required
                                            maxLength={120}
                                        />
                                        <Input
                                            name="acknowledgement_notes"
                                            placeholder={t(
                                                'inspection.acknowledgement_notes',
                                            )}
                                            maxLength={2000}
                                        />
                                        <Button type="submit" size="sm">
                                            <ClipboardCheck className="size-4" />
                                            {t('inspection.acknowledge_button')}
                                        </Button>
                                    </form>
                                )}
                            </CardContent>
                        </Card>
                    ))
                )}
            </div>
        </>
    );
}
