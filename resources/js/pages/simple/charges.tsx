import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Gauge,
    Pause,
    Pencil,
    Play,
    Plus,
    Trash2,
} from 'lucide-react';
import ConfirmDeleteOverlay from '@/components/confirm-delete-overlay';
import { SimpleEditChargeSheet } from '@/components/simple-edit-charge-sheet';
import type { SimpleChargeRow } from '@/components/simple-edit-charge-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatMoney } from '@/lib/format-money';
import { useT } from '@/lib/i18n';
import { overview as overviewIndex } from '@/routes/tenant';
import {
    destroy as destroyCharge,
    update as updateCharge,
} from '@/routes/tenant/charges';
import { index as meterIndex } from '@/routes/tenant/meter-readings';

type Props = {
    charges: SimpleChargeRow[];
    currency: string;
};

function kindLabel(kind: string, t: ReturnType<typeof useT>): string {
    return kind === 'fixed' ? t('charges.every_month') : t('charges.one_time');
}

export default function SimpleCharges({ charges }: Props) {
    const t = useT();
    const { query, setOverlayParam } = useOverlayParam();
    const editId = Number(query.get('edit') ?? 0);
    const deleteId = Number(query.get('delete') ?? 0);
    const editing = charges.find((charge) => charge.id === editId);
    const deleting = charges.find((charge) => charge.id === deleteId);

    function toggleActive(charge: SimpleChargeRow) {
        router.put(
            updateCharge(charge.id).url,
            {
                name: charge.name,
                amount: charge.amount,
                kind: charge.kind,
                is_active: !charge.is_active,
            },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t('charges.title')} />

            <div className="mx-auto w-full max-w-4xl space-y-4 p-4 md:p-6">
                <div>
                    <Button asChild variant="ghost" size="sm" className="-ml-2">
                        <Link href={overviewIndex()}>
                            <ArrowLeft className="size-4" />
                            {t('nav.home')}
                        </Link>
                    </Button>
                    <div className="mt-2 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {t('charges.title')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('charges.subtitle')}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={meterIndex()}>
                                    <Gauge className="size-4" />
                                    {t('meter.title')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={`${overviewIndex().url}?charge=1`}>
                                    <Plus className="size-4" />
                                    {t('charges.add_charge')}
                                </Link>
                            </Button>
                        </div>
                    </div>
                </div>

                {charges.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border p-10 text-center">
                        <p className="font-medium">{t('charges.empty')}</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('charges.empty_hint')}
                        </p>
                        <Button asChild className="mt-3">
                            <Link href={`${overviewIndex().url}?charge=1`}>
                                <Plus className="size-4" />
                                {t('charges.add_charge')}
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <div className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card">
                        {charges.map((charge) => (
                            <div
                                key={charge.id}
                                className="grid gap-2 p-3 sm:flex sm:flex-wrap sm:items-center sm:gap-3 sm:p-4"
                            >
                                <div className="min-w-0 sm:flex-1">
                                    <div className="flex items-center gap-2">
                                        <p className="truncate font-medium">
                                            {charge.name}
                                        </p>
                                        <Badge
                                            variant={
                                                charge.is_active
                                                    ? 'success'
                                                    : 'neutral'
                                            }
                                        >
                                            {charge.is_active
                                                ? kindLabel(charge.kind, t)
                                                : t('charges.paused')}
                                        </Badge>
                                    </div>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {charge.unit_name ?? 'Unit'}
                                        {charge.tenant_name
                                            ? ` · ${charge.tenant_name}`
                                            : ''}
                                        {charge.meta?.previous_reading
                                            ? ` · ${charge.meta.previous_reading} → ${charge.meta.current_reading} @ ${charge.meta.rate}/unit`
                                            : ''}
                                    </p>
                                </div>

                                <div className="flex items-center justify-between gap-2 sm:shrink-0 sm:justify-end">
                                    <span className="font-medium tabular-nums">
                                        {formatMoney(
                                            charge.amount,
                                            charge.currency,
                                        )}
                                    </span>

                                    <div className="flex shrink-0 items-center gap-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Edit ${charge.name}`}
                                            onClick={() =>
                                                setOverlayParam(
                                                    'edit',
                                                    String(charge.id),
                                                    { only: ['charges'] },
                                                )
                                            }
                                        >
                                            <Pencil className="size-4" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={
                                                charge.is_active
                                                    ? `Pause ${charge.name}`
                                                    : `Resume ${charge.name}`
                                            }
                                            onClick={() => toggleActive(charge)}
                                        >
                                            {charge.is_active ? (
                                                <Pause className="size-4" />
                                            ) : (
                                                <Play className="size-4" />
                                            )}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="text-status-danger-fg hover:bg-status-danger-bg"
                                            aria-label={`Delete ${charge.name}`}
                                            onClick={() =>
                                                setOverlayParam(
                                                    'delete',
                                                    String(charge.id),
                                                    { only: ['charges'] },
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {editing && (
                    <SimpleEditChargeSheet
                        charge={editing}
                        open
                        onClose={() =>
                            setOverlayParam('edit', null, {
                                only: ['charges'],
                            })
                        }
                    />
                )}

                {deleting && (
                    <ConfirmDeleteOverlay
                        open
                        onOpenChange={(next) => {
                            if (!next) {
                                setOverlayParam('delete', null, {
                                    only: ['charges'],
                                });
                            }
                        }}
                        action={destroyCharge(deleting.id).url}
                        title={`Delete ${deleting.name}?`}
                        description="This removes the charge from the tenant's balance."
                        requirePassword={false}
                        closeOnSuccess
                    />
                )}
            </div>
        </>
    );
}
