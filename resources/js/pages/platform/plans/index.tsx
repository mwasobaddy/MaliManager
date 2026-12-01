import { Head, router } from '@inertiajs/react';
import { Form, usePage } from '@inertiajs/react';
import type { ColumnDef, SortingState } from '@tanstack/react-table';
import {
    Download,
    Layers,
    ListFilter,
    MoreHorizontal,
    SquarePen,
    Plus,
    Search,
    Trash2,
    Upload,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { ActionIconButton } from '@/components/action-icon-button';
import { BulkDeleteBar } from '@/components/bulk-delete-bar';
import ConfirmDeleteOverlay from '@/components/confirm-delete-overlay';
import ConfirmDialog from '@/components/confirm-dialog';
import { CsvImportSheet, downloadCsv } from '@/components/csv-actions';
import { CsvExportSheet } from '@/components/csv-export-sheet';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import { LabelledIconButton } from '@/components/labelled-icon-button';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { StatusIcon, StatusPowerToggle } from '@/components/status-cell';
import type { StatusTone } from '@/components/status-cell';
import { TableOverflowMenu } from '@/components/table-overflow-menu';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Pagination } from '@/components/ui/pagination';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Textarea } from '@/components/ui/textarea';
import * as planRoutes from '@/routes/platform/plans';
import { bulk as trashBulk } from '@/routes/platform/trash';

type PlanRow = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    currency: string;
    price: number;
    properties_limit: number | null;
    units_limit: number | null;
    has_dedicated_db: boolean;
    has_custom_domain: boolean;
    has_email_notifications: boolean;
    has_sms_notifications: boolean;
    features: string[];
    is_active: boolean;
    sort_order: number;
    organizations_count: number;
    deletable: boolean;
};

type Props = {
    plans: {
        data: PlanRow[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { search: string; status: string };
    sort: { column: string | null; direction: 'asc' | 'desc' };
    /**
     * The row the URL points at, when it is not on the current page. The
     * controller only fills this in for a `?plan=` id the paginated result set
     * does not already contain.
     */
    focusedPlan?: PlanRow | null;
};

const STATUS_TONES: Record<string, StatusTone> = {
    active: 'success',
    inactive: 'warning',
};

/** Debounce so a fast typist issues one request, not one per keystroke. */
const SEARCH_DEBOUNCE_MS = 350;

export default function PlansIndex({
    plans,
    filters,
    sort,
    focusedPlan,
}: Props) {
    const page = usePage();
    const permissions = (page.props.auth?.permissions ?? []) as string[];
    const canCreate = permissions.includes('plan.create');
    const canEdit = permissions.includes('plan.edit');
    const canDelete = permissions.includes('plan.delete');
    const canImport = permissions.includes('plan.import');
    const canExport = permissions.includes('plan.export');

    const errors = (page.props.errors ?? {}) as Record<string, string>;

    const [isTableLoading, setIsTableLoading] = useState(false);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [statusTarget, setStatusTarget] = useState<PlanRow | null>(null);
    const [isMoreOpen, setIsMoreOpen] = useState(false);

    // Read query params off Inertia's page.url, NOT window.location. Inertia
    // pushes history *after* React renders, so window.location is stale during
    // render and nothing re-renders afterwards — the overlay would not open
    // until a full page load. page.url is part of the reactive page object.
    const query = useMemo(() => {
        const index = page.url.indexOf('?');

        return new URLSearchParams(index === -1 ? '' : page.url.slice(index));
    }, [page.url]);

    const viewedId = Number(query.get('plan'));
    const isViewOpen = Number.isFinite(viewedId) && viewedId > 0;
    // Prefer the row already on this page; fall back to the one the server
    // fetched for the URL. That fallback is what makes a shared link to a row
    // on another page work, and is why this overlay does not need its own page.
    const viewedPlan = isViewOpen
        ? (plans.data.find((plan) => plan.id === viewedId) ?? focusedPlan)
        : undefined;

    // One row sheet with switchable content rather than a sheet per action:
    // stacking Radix modals fights over the focus trap and double-dims the page.
    type RowMode = 'view' | 'edit';
    const requestedMode = query.get('mode');
    const rowMode: RowMode = requestedMode === 'edit' ? 'edit' : 'view';
    // Delete is a Modal, not a third mode of the row sheet. A destructive gate
    // needs the centred backdrop that blocks the rest of the page, and the
    // sheet's footer is not the place for a password field.
    const isDeleteOpen = requestedMode === 'delete' && isViewOpen;
    const isCreateOpen = query.get('create') === '1';
    const isImportOpen = query.get('import') === '1';
    const isExportOpen = query.get('export') === '1';

    // `query.has()` is true even for an empty value, and closing navigates to
    // `filters=` — so comparing against '' is what actually closes the sheet.
    const isFiltersOpen =
        query.get('filters') !== null && query.get('filters') !== '';

    /**
     * Changes only the URL, never the result set — opening or closing a sheet.
     * No prop is requested because nothing on the page changes with the URL.
     */
    function navigate(
        params: Record<string, string | number>,
        options?: { replace?: boolean },
    ) {
        router.get(planRoutes.index().url, params, {
            preserveState: true,
            replace: options?.replace ?? false,
            only: ['plans', 'filters', 'sort'],
        });
    }

    /**
     * Replaces the visible rows, so the table shows a skeleton while in flight.
     */
    function refetchTable(
        params: Record<string, string | number>,
        options?: { replace?: boolean },
    ) {
        setIsTableLoading(true);

        router.get(planRoutes.index().url, params, {
            preserveState: true,
            replace: options?.replace ?? false,
            only: ['plans', 'filters', 'sort'],
            onFinish: () => setIsTableLoading(false),
        });
    }

    // Overlays push history so Back closes them; closing replaces so Back does
    // not walk back through every sheet the user opened.
    function setOverlayParam(
        key: string,
        value: string | null,
        options?: {
            replace?: boolean;
            /** Extra params to carry through, e.g. the row being opened. */
            keep?: Record<string, string>;
        },
    ) {
        navigate(
            {
                search: filters.search,
                status: filters.status,
                sort: sort.column ?? '',
                direction: sort.direction,
                ...(options?.keep ?? {}),
                [key]: value ?? '',
            },
            { replace: options?.replace },
        );
    }

    /** Close the row sheet, dropping both the row id and the mode. */
    function closeRowSheet() {
        navigate(
            {
                search: filters.search,
                status: filters.status,
                sort: sort.column ?? '',
                direction: sort.direction,
            },
            { replace: true },
        );
    }

    function setStatus(plan: PlanRow, isActive: boolean) {
        setStatusTarget(null);
        router.patch(
            planRoutes.status(plan.id),
            { is_active: isActive },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    // Keep the status filter honest: if you deactivate while
                    // filtering by "active", the row no longer belongs.
                    if (
                        filters.status &&
                        (filters.status === 'active') !== isActive
                    ) {
                        refetchTable(
                            {
                                search: filters.search,
                                status: filters.status,
                                sort: sort.column ?? '',
                                direction: sort.direction,
                            },
                            { replace: true },
                        );
                    }
                },
            },
        );
    }

    /**
     * Opens the row overlay in `mode`. Every mode is available on every
     * viewport — on a phone the overlay is a bottom drawer rather than a side
     * sheet, but nothing has to be reached by redirecting to a separate page.
     */
    function openRow(plan: PlanRow, mode: RowMode) {
        setOverlayParam('mode', mode, {
            replace: mode === 'view',
            keep: { plan: String(plan.id) },
        });
    }

    function openDelete(plan: PlanRow) {
        setOverlayParam('mode', 'delete', {
            keep: { plan: String(plan.id) },
        });
    }

    function changePage(nextPage: number) {
        refetchTable({
            search: filters.search,
            status: filters.status,
            sort: sort.column ?? '',
            direction: sort.direction,
            page: nextPage,
        });
    }

    function applySorting(next: SortingState) {
        const first = next[0];
        refetchTable(
            {
                search: filters.search,
                status: filters.status,
                sort: first?.id ?? '',
                direction: first?.desc ? 'desc' : 'asc',
            },
            { replace: true },
        );
    }

    // Live search: local input for responsiveness, debounced server round-trip.
    const [searchDraft, setSearchDraft] = useState(filters.search);
    const firstRender = useRef(true);

    useEffect(() => {
        // Never fire on mount — the server already sent the filtered result.
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        if (searchDraft === filters.search) {
            return;
        }

        const timer = window.setTimeout(() => {
            refetchTable(
                {
                    search: searchDraft,
                    status: filters.status,
                    sort: sort.column ?? '',
                    direction: sort.direction,
                },
                { replace: true },
            );
        }, SEARCH_DEBOUNCE_MS);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [searchDraft]);

    // Keep the box in step with Back/Forward and with the filters overlay
    // clearing the search. Adjusting during render (rather than in an effect)
    // is React's documented pattern for derived-from-props state, and avoids
    // the extra render pass an effect would cost.
    const [serverSearch, setServerSearch] = useState(filters.search);

    if (filters.search !== serverSearch) {
        setServerSearch(filters.search);
        setSearchDraft(filters.search);
    }

    // Selection never outlives the page: a refetch that drops a row also
    // drops its tick, so the bulk payload can only name visible rows.
    useEffect(() => {
        setSelectedIds((current) =>
            current.filter((id) => plans.data.some((plan) => plan.id === id)),
        );
    }, [plans.data]);

    /** Spoken description of the active filters, for the export sheet. */
    const activeFilterSummary =
        [
            filters.search ? 'the search' : '',
            filters.status ? 'the status filter' : '',
        ]
            .filter(Boolean)
            .join(' and ') || null;

    const columns = useMemo<ColumnDef<PlanRow, unknown>[]>(() => {
        const cells: ColumnDef<PlanRow, unknown>[] = [
            {
                id: 'name',
                accessorKey: 'name',
                header: 'Plan',
                cell: ({ row }) => (
                    <div className="flex items-center gap-2">
                        <Layers className="size-4 shrink-0 text-muted-foreground" />
                        <div className="min-w-0">
                            <div className="truncate font-medium">
                                {row.original.name}
                            </div>
                            <div className="truncate text-xs text-muted-foreground">
                                {row.original.slug}
                            </div>
                        </div>
                    </div>
                ),
            },
            {
                id: 'price',
                accessorKey: 'price',
                header: 'Price',
                meta: { align: 'right' },
                cell: ({ row }) => (
                    <span className="block text-right whitespace-nowrap tabular-nums">
                        {row.original.currency}{' '}
                        {row.original.price.toLocaleString()}
                    </span>
                ),
            },
            {
                // Two numbers in one cell, so there is no single column to sort
                // on and a sort header here would be a lie.
                id: 'limits',
                meta: { hideBelow: 'md' },
                header: 'Limits',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="text-xs whitespace-nowrap">
                        <div>
                            {row.original.properties_limit ?? '∞'}{' '}
                            {row.original.properties_limit === 1
                                ? 'property'
                                : 'properties'}
                        </div>
                        <div className="text-muted-foreground">
                            {row.original.units_limit ?? '∞'}{' '}
                            {row.original.units_limit === 1 ? 'unit' : 'units'}
                        </div>
                    </div>
                ),
            },
            {
                // A count with no useful ordering, and the full list would wrap
                // the row. The tooltip carries every feature.
                id: 'features',
                meta: { hideBelow: 'md' },
                header: 'Features',
                enableSorting: false,
                cell: ({ row }) => {
                    const features = row.original.features;

                    if (features.length === 0) {
                        return <span className="text-xs">—</span>;
                    }

                    return (
                        <span
                            title={features.join('\n')}
                            className="block max-w-40 truncate text-xs sm:max-w-56"
                        >
                            {features.length === 1
                                ? features[0]
                                : `${features.length} features`}
                        </span>
                    );
                },
            },
            {
                id: 'organizations',
                meta: { align: 'right', hideBelow: 'md' },
                accessorKey: 'organizations_count',
                header: 'Organizations',
                cell: ({ row }) => (
                    <span className="block text-right tabular-nums">
                        {row.original.organizations_count}
                    </span>
                ),
            },
            {
                id: 'status',
                accessorKey: 'is_active',
                header: 'Status',
                meta: { align: 'center' },
                cell: ({ row }) => (
                    // Reports state only. The control that changes it is the
                    // Power toggle in the action cell, so this column never
                    // looks editable and the two are not confused.
                    <div className="flex items-center justify-center">
                        <StatusIcon
                            tone={
                                row.original.is_active
                                    ? STATUS_TONES.active
                                    : STATUS_TONES.inactive
                            }
                            label={
                                row.original.is_active ? 'Active' : 'Inactive'
                            }
                        />
                    </div>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => {
                    const plan = row.original;

                    return (
                        <div
                            className="flex justify-end gap-1.5"
                            // The whole row opens the detail sheet; interactive
                            // controls inside it must not also trigger that.
                            onClick={(event) => event.stopPropagation()}
                        >
                            {canEdit && (
                                <StatusPowerToggle
                                    status={
                                        plan.is_active ? 'active' : 'inactive'
                                    }
                                    activeLabel={`Deactivate ${plan.name}`}
                                    inactiveLabel={`Reactivate ${plan.name}`}
                                    // An inactive plan is off sale, not broken,
                                    // so it reads as a warning rather than a
                                    // danger the way a suspended user does.
                                    inactiveTone="warning"
                                    onClick={() => setStatusTarget(plan)}
                                />
                            )}
                            {canEdit && (
                                <ActionIconButton
                                    icon={<SquarePen />}
                                    label={`Edit ${plan.name}`}
                                    color="edit"
                                    onClick={() => openRow(plan, 'edit')}
                                />
                            )}
                            {canDelete && (
                                <ActionIconButton
                                    icon={<Trash2 />}
                                    label={`Delete ${plan.name}`}
                                    color="danger"
                                    disabledReason={
                                        !plan.deletable
                                            ? 'Only its creator or a platform admin can delete this plan.'
                                            : null
                                    }
                                    onClick={() => openDelete(plan)}
                                />
                            )}
                        </div>
                    );
                },
            },
        ];

        return cells;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [
        canEdit,
        canDelete,
        filters.search,
        filters.status,
        sort.column,
        sort.direction,
    ]);

    const sorting = useMemo<SortingState>(
        () =>
            sort.column
                ? [{ id: sort.column, desc: sort.direction === 'desc' }]
                : [],
        [sort.column, sort.direction],
    );

    /** Current filters as export query params, shared by both scopes. */
    function exportParams(scope: 'all' | 'page', columns: string[]) {
        return {
            search: filters.search,
            status: filters.status,
            sort: sort.column ?? '',
            direction: sort.direction,
            scope,
            columns,
            ...(scope === 'page' ? { page: plans.current_page } : {}),
        };
    }

    function runExport(scope: 'all' | 'page', columns: string[]) {
        downloadCsv(
            planRoutes.exportMethod().url,
            exportParams(scope, columns),
        );
        setOverlayParam('export', null, { replace: true });
    }

    return (
        <>
            <Head title="Plans" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex items-center justify-between gap-3">
                    <Heading
                        className="min-w-0 flex-1"
                        level="h1"
                        title="Plans"
                        description="Subscription tiers and their limits."
                    />
                    {canCreate && (
                        <LabelledIconButton
                            icon={<Plus />}
                            label="New plan"
                            tooltip="Create plan"
                            color="primary"
                            onClick={() => setOverlayParam('create', '1')}
                            className="ml-auto max-w-20 sm:max-w-24"
                        />
                    )}
                </div>

                {/*
                 * One card = the table's frame. Search/filters live in a header
                 * band above the rows rather than in their own floating card
                 * (that produced a box-in-box). "New plan" is a page-level CTA
                 * and stays in the page header.
                 *
                 * `gap-0 py-0` is what makes the band flush with the card edge:
                 * the Card's own padding would otherwise inset the search row
                 * relative to the table below it.
                 */}
                <Card className="gap-0 py-0">
                    <div className="flex flex-wrap items-center gap-2 border-b border-border-strong p-4">
                        <div className="relative min-w-56 flex-1">
                            <Search className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                            <Input
                                value={searchDraft}
                                onChange={(event) =>
                                    setSearchDraft(event.target.value)
                                }
                                placeholder="Search name, slug..."
                                aria-label="Search plans"
                                // shadcn Input is bg-transparent, which leaves
                                // the field defined by a 1.2:1 border alone. On
                                // a card surface it needs a fill + a stronger
                                // border to be readable in both schemes.
                                className="border-border-strong bg-background pr-3 pl-9"
                            />
                        </div>
                        <div className="ml-auto hidden items-center gap-2 sm:flex">
                            <ActionIconButton
                                icon={<ListFilter />}
                                label="Filters"
                                color="teal"
                                className="coarse:min-h-9 coarse:min-w-9"
                                onClick={() =>
                                    isFiltersOpen
                                        ? setOverlayParam('filters', null, {
                                              replace: true,
                                          })
                                        : setOverlayParam('filters', '1')
                                }
                            />
                            {canImport && (
                                <ActionIconButton
                                    icon={<Upload />}
                                    label="Import from CSV"
                                    color="teal"
                                    className="coarse:min-h-9 coarse:min-w-9"
                                    onClick={() =>
                                        setOverlayParam('import', '1')
                                    }
                                />
                            )}
                            {canExport && (
                                <ActionIconButton
                                    icon={<Download />}
                                    label="Export"
                                    color="teal"
                                    className="coarse:min-h-9 coarse:min-w-9"
                                    onClick={() =>
                                        setOverlayParam('export', '1')
                                    }
                                />
                            )}
                        </div>
                        <ActionIconButton
                            icon={<MoreHorizontal />}
                            label="More actions"
                            color="teal"
                            className="ml-auto sm:hidden coarse:min-h-9 coarse:min-w-9"
                            onClick={() => setIsMoreOpen(true)}
                        />
                    </div>
                    <BulkDeleteBar
                        pageIds={plans.data.map((plan) => plan.id)}
                        selectedIds={selectedIds}
                        onSelectionChange={setSelectedIds}
                        onDelete={() => setBulkOpen(true)}
                        onClear={() => setSelectedIds([])}
                        canDelete={canDelete}
                        noun="plans"
                    />
                    <DataTable
                        columns={columns}
                        data={plans.data}
                        getRowId={(row) => String(row.id)}
                        sorting={sorting}
                        onSortingChange={applySorting}
                        loading={isTableLoading}
                        loadingRows={15}
                        selectable={canDelete}
                        selectedIds={selectedIds.map(String)}
                        onSelectionChange={(ids) =>
                            setSelectedIds(ids.map(Number))
                        }
                        selectionLabel={(plan) => `Select plan ${plan.name}`}
                        onRowClick={(plan) => openRow(plan, 'view')}
                        empty="No plans match your filters."
                    />
                </Card>

                <Pagination
                    currentPage={plans.current_page}
                    lastPage={plans.last_page}
                    total={plans.total}
                    label="plans"
                    onChange={changePage}
                />
            </div>

            {/* The row sheet: view and edit share one overlay; delete is a modal. */}
            <ResponsiveOverlay
                open={isViewOpen && viewedPlan !== undefined && !isDeleteOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        closeRowSheet();
                    }
                }}
                title={viewedPlan?.name ?? 'Plan'}
                description={
                    !viewedPlan
                        ? 'This plan is not on the current page of results.'
                        : rowMode === 'edit'
                          ? 'Update pricing, limits and enabled features.'
                          : 'Details for this plan.'
                }
                footer={
                    rowMode === 'edit' && viewedPlan ? (
                        <OverlayFooter
                            onCancel={closeRowSheet}
                            actions={[
                                {
                                    label: 'Save changes',
                                    form: 'plan-edit-form',
                                    type: 'submit',
                                },
                            ]}
                        />
                    ) : (
                        <OverlayFooter
                            onCancel={closeRowSheet}
                            actions={[
                                {
                                    label: 'Edit',
                                    tone: 'secondary',
                                    icon: <SquarePen className="size-4" />,
                                    onClick: () =>
                                        viewedPlan &&
                                        openRow(viewedPlan, 'edit'),
                                    ...(canEdit ? {} : { disabled: true }),
                                },
                                {
                                    label: 'Delete',
                                    tone: 'danger-ghost',
                                    icon: <Trash2 className="size-4" />,
                                    onClick: () =>
                                        viewedPlan && openDelete(viewedPlan),
                                    ...(canDelete ? {} : { disabled: true }),
                                },
                            ]}
                        />
                    )
                }
            >
                {viewedPlan &&
                    (rowMode === 'edit' ? (
                        <Form
                            key={viewedPlan.id}
                            id="plan-edit-form"
                            method="patch"
                            action={planRoutes.update(viewedPlan.id)}
                            onSuccess={() => closeRowSheet()}
                        >
                            <PlanFormFields plan={viewedPlan} errors={errors} />
                        </Form>
                    ) : (
                        <PlanDetail plan={viewedPlan} />
                    ))}
            </ResponsiveOverlay>

            {canDelete && viewedPlan && (
                <ConfirmDeleteOverlay
                        requirePassword={false}
                    open={isDeleteOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeRowSheet();
                        }
                    }}
                    action={planRoutes.destroy(viewedPlan.id).url}
                    title={`Delete ${viewedPlan.name}?`}
                    description={
                        <>
                            Deleting{' '}
                            <span className="font-medium">
                                {viewedPlan.name}
                            </span>{' '}
                            takes it off sale, so no new organization can be put
                            on it. Organizations already on it are unaffected
                            and the tier can be restored. Confirm with your
                            password — this cannot be undone.
                        </>
                    }
                />
            )}

            {canDelete && bulkOpen && selectedIds.length > 0 && (
                <ConfirmDeleteOverlay
                        requirePassword={false}
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setBulkOpen(false);
                        }
                    }}
                    action={trashBulk().url}
                    payload={{ module: 'plans', ids: selectedIds }}
                    title={
                        selectedIds.length === 1
                            ? 'Delete this plan?'
                            : `Delete ${selectedIds.length} plans?`
                    }
                    description="They move to trash, where they can be restored or permanently deleted."
                    submitLabel={
                        selectedIds.length === 1
                            ? 'Delete plan'
                            : `Delete ${selectedIds.length} plans`
                    }
                    processingLabel="Deleting…"
                    onSuccess={() => {
                        setSelectedIds([]);
                        setBulkOpen(false);
                    }}
                />
            )}

            {canEdit && (
                <ConfirmDialog
                    open={statusTarget !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setStatusTarget(null);
                        }
                    }}
                    title={
                        statusTarget?.is_active
                            ? `Deactivate ${statusTarget?.name ?? ''}?`
                            : `Reactivate ${statusTarget?.name ?? ''}?`
                    }
                    description={
                        statusTarget?.is_active
                            ? 'The tier comes off sale; organizations already on it are unaffected.'
                            : 'The tier goes back on sale for new organizations.'
                    }
                    confirmLabel={
                        statusTarget?.is_active ? 'Deactivate' : 'Reactivate'
                    }
                    onConfirm={() =>
                        statusTarget &&
                        setStatus(statusTarget, !statusTarget.is_active)
                    }
                />
            )}

            <ResponsiveOverlay
                open={isCreateOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        setOverlayParam('create', null, { replace: true });
                    }
                }}
                title="Create plan"
                description="Define pricing, limits and enabled features for this tier."
                footer={
                    <OverlayFooter
                        onCancel={() =>
                            setOverlayParam('create', null, { replace: true })
                        }
                        actions={[
                            {
                                label: 'Create plan',
                                form: 'plan-create-form',
                                type: 'submit',
                            },
                        ]}
                    />
                }
            >
                <Form
                    id="plan-create-form"
                    method="post"
                    action={planRoutes.store()}
                    onSuccess={() =>
                        setOverlayParam('create', null, { replace: true })
                    }
                >
                    <PlanFormFields errors={errors} />
                </Form>
            </ResponsiveOverlay>

            <ResponsiveOverlay
                open={isFiltersOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        setOverlayParam('filters', null, { replace: true });
                    }
                }}
                title="Filters"
                description="Narrow the list of plans."
                footer={
                    <OverlayFooter
                        onCancel={() =>
                            setOverlayParam('filters', null, { replace: true })
                        }
                        cancelLabel="Close"
                        actions={[
                            {
                                label: 'Clear all',
                                tone: 'secondary',
                                onClick: () =>
                                    refetchTable(
                                        {
                                            search: '',
                                            status: '',
                                            sort: sort.column ?? '',
                                            direction: sort.direction,
                                        },
                                        { replace: true },
                                    ),
                            },
                        ]}
                    />
                }
            >
                <div className="grid gap-4 py-2">
                    <fieldset className="grid gap-2">
                        <legend className="text-sm font-medium">Status</legend>
                        {/* Radix Select reserves the empty value for its
                            placeholder, so "Any status" is not expressible as
                            an item. Three options is also fewer taps than
                            opening a dropdown. */}
                        <RadioGroup
                            value={filters.status || 'any'}
                            onValueChange={(value) =>
                                refetchTable(
                                    {
                                        search: filters.search,
                                        status: value === 'any' ? '' : value,
                                        sort: sort.column ?? '',
                                        direction: sort.direction,
                                        filters: '1',
                                    },
                                    { replace: true },
                                )
                            }
                            className="grid gap-2"
                        >
                            {[
                                ['any', 'Any status'],
                                ['active', 'Active'],
                                ['inactive', 'Inactive'],
                            ].map(([value, text]) => (
                                <div
                                    key={value}
                                    className="flex items-center gap-2"
                                >
                                    <RadioGroupItem
                                        id={`filter-status-${value}`}
                                        value={value}
                                    />
                                    <Label
                                        htmlFor={`filter-status-${value}`}
                                        className="cursor-pointer"
                                    >
                                        {text}
                                    </Label>
                                </div>
                            ))}
                        </RadioGroup>
                    </fieldset>

                    <div className="grid gap-2">
                        <Label htmlFor="filter-search">Search</Label>
                        <Input
                            id="filter-search"
                            value={searchDraft}
                            onChange={(event) =>
                                setSearchDraft(event.target.value)
                            }
                            placeholder="Name, slug..."
                        />
                        {errors.search && (
                            <p className="text-xs text-destructive">
                                {errors.search}
                            </p>
                        )}
                    </div>
                </div>
            </ResponsiveOverlay>

            <TableOverflowMenu
                open={isMoreOpen}
                onOpenChange={setIsMoreOpen}
                actions={[
                    {
                        icon: <ListFilter />,
                        label: 'Filters',
                        onSelect: () => setOverlayParam('filters', '1'),
                    },
                    ...(canImport
                        ? [
                              {
                                  icon: <Upload />,
                                  label: 'Import from CSV',
                                  onSelect: () =>
                                      setOverlayParam('import', '1'),
                              },
                          ]
                        : []),
                    ...(canExport
                        ? [
                              {
                                  icon: <Download />,
                                  label: 'Export',
                                  onSelect: () =>
                                      setOverlayParam('export', '1'),
                              },
                          ]
                        : []),
                ]}
            />

            <CsvExportSheet
                open={isExportOpen}
                onClose={() =>
                    setOverlayParam('export', null, { replace: true })
                }
                canExport={canExport}
                total={plans.total}
                pageCount={plans.data.length}
                currentPage={plans.current_page}
                activeFilters={activeFilterSummary}
                columns={[
                    'Name',
                    'Slug',
                    'Description',
                    'Currency',
                    'Price',
                    'Properties limit',
                    'Units limit',
                    'Features',
                    'Sort order',
                    'Active',
                ]}
                onExport={runExport}
            />

            <CsvImportSheet
                open={isImportOpen}
                onClose={() =>
                    setOverlayParam('import', null, { replace: true })
                }
                route={planRoutes.importMethod}
                idPrefix="plans"
                title="Import plans"
                description="Upload a CSV to create plan records."
                required={['Name', 'Slug', 'Price']}
                optional={[
                    'Description',
                    'Currency',
                    'Properties Limit',
                    'Units Limit',
                    'Features (pipe-separated)',
                    'Sort Order',
                    'Active',
                ]}
                canImport={canImport}
                buttonLabel="Import plans"
            />
        </>
    );
}

function FieldError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return <p className="text-xs text-destructive">{message}</p>;
}

/** Read-only summary of a plan, for the row sheet's default mode. */
function PlanDetail({ plan }: { plan: PlanRow }) {
    const flags: [string, boolean][] = [
        ['Dedicated database', plan.has_dedicated_db],
        ['Custom domain', plan.has_custom_domain],
        ['Email notifications', plan.has_email_notifications],
        ['SMS notifications', plan.has_sms_notifications],
    ];

    return (
        <div className="grid gap-4 py-2">
            {plan.description && (
                <p className="text-sm text-muted-foreground">
                    {plan.description}
                </p>
            )}

            <dl className="grid gap-3 text-sm">
                {[
                    ['Slug', plan.slug],
                    [
                        'Price',
                        `${plan.currency} ${plan.price.toLocaleString()}`,
                    ],
                    [
                        'Properties limit',
                        plan.properties_limit === null
                            ? 'Unlimited'
                            : String(plan.properties_limit),
                    ],
                    [
                        'Units limit',
                        plan.units_limit === null
                            ? 'Unlimited'
                            : String(plan.units_limit),
                    ],
                    ['Sort order', String(plan.sort_order)],
                    ['Organizations', String(plan.organizations_count)],
                    ['Status', plan.is_active ? 'Active' : 'Inactive'],
                ].map(([label, value]) => (
                    <div
                        key={label}
                        className="grid grid-cols-[9rem_1fr] gap-2"
                    >
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="min-w-0 break-words">{value}</dd>
                    </div>
                ))}
            </dl>

            <div className="grid gap-2">
                <div className="text-sm font-medium">Included features</div>
                {plan.features.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        None listed.
                    </p>
                ) : (
                    <ul className="grid gap-1 text-sm text-muted-foreground">
                        {plan.features.map((feature) => (
                            <li key={feature}>{feature}</li>
                        ))}
                    </ul>
                )}
            </div>

            <div className="grid gap-2">
                <div className="text-sm font-medium">Capabilities</div>
                <ul className="grid gap-1 text-sm text-muted-foreground">
                    {flags.map(([label, enabled]) => (
                        <li key={label}>
                            {label}: {enabled ? 'yes' : 'no'}
                        </li>
                    ))}
                </ul>
            </div>
        </div>
    );
}

/**
 * The create and edit forms share one component.
 *
 * Two of these controls do not serialise themselves, and that is the whole
 * reason this is not plain markup:
 *
 * - The shadcn `Checkbox` renders a `<button>`, so a checked box submits
 *   nothing. Each one is paired with a hidden input carrying "1"/"0", which
 *   the `boolean` rule accepts and which is present whether or not the box is
 *   ticked — that is what makes "false" submittable at all.
 * - `features` is validated as an array but is edited as one-per-line text, so
 *   the textarea is unnamed and the split lines ride as `features[]` inputs.
 *
 * With no features and no name on the textarea, nothing is sent for
 * `features`, which the request treats as nullable.
 */
function PlanFormFields({
    plan,
    errors,
}: {
    plan?: PlanRow;
    errors: Record<string, string>;
}) {
    const [featuresText, setFeaturesText] = useState(
        plan?.features.join('\n') ?? '',
    );
    const [flags, setFlags] = useState({
        is_active: plan?.is_active ?? true,
        has_dedicated_db: plan?.has_dedicated_db ?? false,
        has_custom_domain: plan?.has_custom_domain ?? false,
        has_email_notifications: plan?.has_email_notifications ?? false,
        has_sms_notifications: plan?.has_sms_notifications ?? false,
    });

    const featureLines = featuresText
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);

    const flagFields: [keyof typeof flags, string][] = [
        ['is_active', 'Active (available for new organizations)'],
        ['has_dedicated_db', 'Dedicated database'],
        ['has_custom_domain', 'Custom domain'],
        ['has_email_notifications', 'Email notifications'],
        ['has_sms_notifications', 'SMS notifications'],
    ];

    return (
        <div className="grid gap-3 py-2">
            <div className="grid gap-2">
                <Label htmlFor="plan-name">Name</Label>
                <Input
                    id="plan-name"
                    name="name"
                    defaultValue={plan?.name ?? ''}
                    required
                />
                <FieldError message={errors.name} />
            </div>

            <div className="grid gap-2 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="plan-slug">Slug</Label>
                    <Input
                        id="plan-slug"
                        name="slug"
                        defaultValue={plan?.slug ?? ''}
                        required
                    />
                    <FieldError message={errors.slug} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="plan-sort_order">Sort order</Label>
                    <Input
                        id="plan-sort_order"
                        name="sort_order"
                        type="number"
                        min={0}
                        defaultValue={String(plan?.sort_order ?? 0)}
                    />
                    <FieldError message={errors.sort_order} />
                </div>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="plan-description">Description</Label>
                <Textarea
                    id="plan-description"
                    name="description"
                    rows={2}
                    defaultValue={plan?.description ?? ''}
                />
                <FieldError message={errors.description} />
            </div>

            <div className="grid gap-2 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="plan-currency">Currency</Label>
                    <Input
                        id="plan-currency"
                        name="currency"
                        maxLength={3}
                        defaultValue={plan?.currency ?? 'KES'}
                        required
                    />
                    <FieldError message={errors.currency} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="plan-price">Price (per period)</Label>
                    <Input
                        id="plan-price"
                        name="price"
                        type="number"
                        min={0}
                        defaultValue={String(plan?.price ?? 0)}
                        required
                    />
                    <FieldError message={errors.price} />
                </div>
            </div>

            <div className="grid gap-2 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="plan-properties_limit">
                        Properties limit
                    </Label>
                    <Input
                        id="plan-properties_limit"
                        name="properties_limit"
                        type="number"
                        min={0}
                        placeholder="Unlimited"
                        defaultValue={
                            plan?.properties_limit === null ||
                            plan?.properties_limit === undefined
                                ? ''
                                : String(plan.properties_limit)
                        }
                    />
                    <FieldError message={errors.properties_limit} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="plan-units_limit">Units limit</Label>
                    <Input
                        id="plan-units_limit"
                        name="units_limit"
                        type="number"
                        min={0}
                        placeholder="Unlimited"
                        defaultValue={
                            plan?.units_limit === null ||
                            plan?.units_limit === undefined
                                ? ''
                                : String(plan.units_limit)
                        }
                    />
                    <FieldError message={errors.units_limit} />
                </div>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="plan-features">Features (one per line)</Label>
                <Textarea
                    id="plan-features"
                    rows={4}
                    value={featuresText}
                    onChange={(event) => setFeaturesText(event.target.value)}
                    placeholder={'SMS alerts\nPriority support'}
                />
                {featureLines.map((feature, index) => (
                    <input
                        key={`${feature}-${index}`}
                        type="hidden"
                        name="features[]"
                        value={feature}
                    />
                ))}
                <FieldError message={errors.features} />
            </div>

            <div className="grid gap-3 pt-1">
                {flagFields.map(([name, text]) => (
                    <div key={name} className="flex items-center gap-2">
                        <Checkbox
                            id={`plan-${name}`}
                            checked={flags[name]}
                            onCheckedChange={(value) =>
                                setFlags((previous) => ({
                                    ...previous,
                                    [name]: Boolean(value),
                                }))
                            }
                        />
                        <Label
                            htmlFor={`plan-${name}`}
                            className="cursor-pointer text-sm font-normal"
                        >
                            {text}
                        </Label>
                        <input
                            type="hidden"
                            name={name}
                            value={flags[name] ? '1' : '0'}
                            readOnly
                        />
                    </div>
                ))}
            </div>
        </div>
    );
}

PlansIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Plans', href: planRoutes.index().url },
    ],
};
