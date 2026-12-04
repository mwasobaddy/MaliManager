import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';
import {
    catchup,
    index as ownerStatementsIndex,
} from '@/routes/tenant/owner-statements';

type PropertyPlan = {
    property_id: number;
    property: string;
    months: string[];
};

type Props = {
    property_plan: PropertyPlan[];
    combined_months: string[];
};

export default function OwnerCatchupPreview({
    property_plan,
    combined_months,
}: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('owner.catchup_title')} />
            <div className="mx-auto w-full max-w-3xl space-y-4 p-4 md:p-6">
                <Button asChild variant="ghost" size="sm" className="-ml-2">
                    <Link href={ownerStatementsIndex()}>
                        <ArrowLeft className="size-4" />
                        {t('owner.title')}
                    </Link>
                </Button>
                <h1 className="text-2xl font-semibold tracking-tight">
                    {t('owner.catchup_title')}
                </h1>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <p className="text-sm text-muted-foreground">
                        {t('owner.catchup_subtitle')}
                    </p>
                    {(property_plan.length > 0 ||
                        combined_months.length > 0) && (
                        <Button
                            type="button"
                            onClick={() =>
                                router.post(
                                    catchup().url,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {t('owner.catchup_queue')}
                        </Button>
                    )}
                </div>

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('owner.catchup_combined')}
                    </h2>
                    <div className="rounded-xl border border-border bg-card p-3 text-sm">
                        {combined_months.length === 0 ? (
                            <p className="text-muted-foreground">
                                {t('owner.catchup_none')}
                            </p>
                        ) : (
                            <p>{combined_months.join(' · ')}</p>
                        )}
                    </div>
                </section>

                <section>
                    <h2 className="mb-2 text-sm font-semibold">
                        {t('owner.catchup_properties')}
                    </h2>
                    <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card text-sm">
                        {property_plan.length === 0 ? (
                            <p className="p-3 text-muted-foreground">
                                {t('owner.catchup_none')}
                            </p>
                        ) : (
                            property_plan.map((property) => (
                                <div key={property.property_id} className="p-3">
                                    <p className="font-medium">
                                        {property.property}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {property.months.join(' · ')}
                                    </p>
                                </div>
                            ))
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}
