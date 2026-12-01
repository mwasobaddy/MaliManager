import { Head, router } from '@inertiajs/react';
import { Form, usePage } from '@inertiajs/react';
import type { ColumnDef, SortingState } from '@tanstack/react-table';
import {
    Building2,
    Download,
    ListFilter,
    LogIn,
    MoreHorizontal,
    SquarePen,
    Plus,
    Search,
    Trash2,
    Upload,
    X,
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
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Pagination } from '@/components/ui/pagination';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import * as orgRoutes from '@/routes/platform/organizations';
import { bulk as trashBulk } from '@/routes/platform/trash';

type OrganizationRow = {
    id: number;
    name: string;
    slug: string;
    email: string | null;
    phone: string | null;
    status: string;
    status_label: string;
    plan: string | null;
    plan_id: number | null;
    domain: string | null;
    users_count: number;
    created_at: string | null;
    /**
     * Why this organization's owner cannot be impersonated, or null when it
     * can. Mirrors the endpoint's own checks so the button can explain itself
     * instead of failing after the click.
     */
    impersonation_blocked_reason: string | null;
    deletable: boolean;
};

type Props = {
    organizations: {
        data: OrganizationRow[];
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { search: string; status: string };
    sort: { column: string | null; direction: 'asc' | 'desc' };
    /**
     * The row the URL points at, when it is not on the current page. The
     * controller only fills this in for a `?organization=` id the paginated
     * result set does not already contain.
     */
    focusedOrganization?: OrganizationRow | null;
    plans: { id: number; name: string; slug: string }[];
    /** Optional server-side: absent until the create sheet asks for it. */
    owners?: { id: number; name: string; email: string }[];
};

const STATUS_TONES: Record<string, StatusTone> = {
    active: 'success',
    suspended: 'danger',
};

/** Debounce so a fast typist issues one request, not one per keystroke. */
const SEARCH_DEBOUNCE_MS = 350;

export default function OrganizationsIndex({
    organizations,
    filters,
    sort,
    focusedOrganization,
    plans,
    owners,
}: Props) {
    const [isTableLoading, setIsTableLoading] = useState(false);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [statusTarget, setStatusTarget] = useState<OrganizationRow | null>(
        null,
    );
    const [isMoreOpen, setIsMoreOpen] = useState(false);
    const page = usePage();
    const permissions = (page.props.auth?.permissions ?? []) as string[];
    const canCreate = permissions.includes('organization.create');
    const canEdit = permissions.includes('organization.edit');
    const canDelete = permissions.includes('organization.delete');
    const canExport = permissions.includes('organization.export');
    const canImport = permissions.includes('organization.import');
    const canImpersonate = permissions.includes('organization.impersonate');

    const errors = (page.props.errors ?? {}) as Record<string, string>;

    const [ownerMode, setOwnerMode] = useState<'existing' | 'new'>('existing');

    // Read query params off Inertia's page.url, NOT window.location. Inertia
    // pushes history *after* React renders, so window.location is stale during
    // render and nothing re-renders afterwards — the overlay would not open
    // until a full page load. page.url is part of the reactive page object.
    const query = useMemo(() => {
        const index = page.url.indexOf('?');

        return new URLSearchParams(index === -1 ? '' : page.url.slice(index));
    }, [page.url]);

    const viewedId = Number(query.get('organization'));
    const isViewOpen = Number.isFinite(viewedId) && viewedId > 0;
    // Prefer the row already on this page; fall back to the one the server
    // fetched for the URL. That fallback is what makes a shared link to a row
    // on another page work, and is why this overlay does not need its own page.
    const viewedOrganization = isViewOpen
        ? (organizations.data.find(
              (organization) => organization.id === viewedId,
          ) ?? focusedOrganization)
        : undefined;

    /** Spoken description of the active filters, for the export sheet. */
    const activeFilterSummary =
        [
            filters.search ? 'the search' : '',
            filters.status ? 'the status filter' : '',
        ]
            .filter(Boolean)
            .join(' and ') || null;

    const isExportOpen = query.get('export') === '1';
    const isImportOpen = query.get('import') === '1';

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

    /**
     * The filters the export has to carry. Reusing them is the point: "Export
     * all" must mean "everything the table is showing", not "everything".
     */
    function exportParams(scope: 'all' | 'page', columns: string[]) {
        return {
            search: filters.search,
            status: filters.status,
            scope,
            columns,
            ...(scope === 'page' ? { page: organizations.current_page } : {}),
        };
    }

    function runExport(scope: 'all' | 'page', columns: string[]) {
        downloadCsv(orgRoutes.exportMethod().url, exportParams(scope, columns));
        setOverlayParam('export', null, { replace: true });
    }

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
        router.get(orgRoutes.index().url, params, {
            preserveState: true,
            replace: options?.replace ?? false,
            only: ['organizations', 'filters', 'sort'],
        });
    }

    /**
     * Replaces the visible rows, so the table shows a skeleton while in flight.
     * `only` keeps this off the optional owner list and the plan list.
     */
    function refetchTable(
        params: Record<string, string | number>,
        options?: { replace?: boolean },
    ) {
        setIsTableLoading(true);

        router.get(orgRoutes.index().url, params, {
            preserveState: true,
            replace: options?.replace ?? false,
            only: ['organizations', 'filters', 'sort'],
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

    function setStatus(
        organization: OrganizationRow,
        status: 'active' | 'suspended',
    ) {
        setStatusTarget(null);
        router.patch(
            orgRoutes.status(organization.id),
            { status },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    // Keep the status filter honest: if you suspend while
                    // filtering by "active", the row no longer belongs.
                    if (filters.status && filters.status !== status) {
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
     * Open the row sheet in a given mode. On a narrow screen the same actions
     * fall back to their full pages, which have room for the longer forms.
     */
    /**
     * Opens the row overlay in `mode`. Every mode is available on every
     * viewport — on a phone the overlay is a bottom drawer rather than a side
     * sheet, but nothing has to be reached by redirecting to a separate page.
     */
    function openRow(organization: OrganizationRow, mode: RowMode) {
        setOverlayParam('mode', mode, {
            replace: mode === 'view',
            keep: { organization: String(organization.id) },
        });
    }

    function openDelete(organization: OrganizationRow) {
        setOverlayParam('mode', 'delete', {
            keep: { organization: String(organization.id) },
        });
    }

    function openCreateSheet() {
        setOverlayParam('create', '1');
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

    // `owners` is an optional prop: the server does not send it unless asked.
    // Fetch it the first time the create sheet opens, and only then. Loading is
    // derived from the prop being absent rather than tracked separately, so there
    // is no second source of truth to fall out of sync with the request.
    useEffect(() => {
        if (isCreateOpen && owners === undefined) {
            router.reload({ only: ['owners'] });
        }
    }, [isCreateOpen, owners]);

    // Selection never outlives the page: a refetch that drops a row also
    // drops its tick, so the bulk payload can only name visible rows.
    useEffect(() => {
        setSelectedIds((current) =>
            current.filter((id) =>
                organizations.data.some(
                    (organization) => organization.id === id,
                ),
            ),
        );
    }, [organizations.data]);

    const columns = useMemo<ColumnDef<OrganizationRow, unknown>[]>(() => {
        const cells: ColumnDef<OrganizationRow, unknown>[] = [
            {
                id: 'name',
                accessorKey: 'name',
                header: 'Organization',
                cell: ({ row }) => (
                    <div className="flex items-center gap-2">
                        <Building2 className="size-4 shrink-0 text-muted-foreground" />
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
                id: 'plan',
                accessorKey: 'plan',
                header: 'Plan',
                cell: ({ row }) => row.original.plan ?? '—',
            },
            {
                // Host string, not a meaningful ordering key — deliberately
                // not sortable (enableSorting: false).
                id: 'domain',
                accessorKey: 'domain',
                header: 'Domain',
                enableSorting: false,
                meta: { hideBelow: 'md' },
                cell: ({ row }) => {
                    const domain = row.original.domain;

                    if (!domain) {
                        return <span className="text-xs">—</span>;
                    }

                    // Truncate rather than wrap, so the row height stays
                    // constant; the full host is available on hover and to
                    // screen readers via the title.
                    return (
                        <span
                            title={domain}
                            className="block max-w-40 truncate text-xs sm:max-w-56"
                        >
                            {domain}
                        </span>
                    );
                },
            },
            {
                id: 'members',
                accessorKey: 'users_count',
                header: 'Members',
                meta: { align: 'right', hideBelow: 'md' },
                cell: ({ row }) => (
                    <span className="block text-right tabular-nums">
                        {row.original.users_count}
                    </span>
                ),
            },
            {
                id: 'status',
                accessorKey: 'status',
                header: 'Status',
                meta: { align: 'center' },
                cell: ({ row }) => {
                    const organization = row.original;

                    return (
                        // Reports state only. The control that changes it is the
                        // Power toggle in the action cell, so this column never
                        // looks editable and the two are not confused.
                        <div className="flex items-center justify-center">
                            <StatusIcon
                                tone={
                                    STATUS_TONES[organization.status] ?? 'muted'
                                }
                                label={organization.status_label}
                            />
                        </div>
                    );
                },
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => {
                    const organization = row.original;

                    return (
                        <div
                            className="flex justify-end gap-1.5"
                            // The whole row opens the detail sheet; interactive
                            // controls inside it must not also trigger that.
                            onClick={(event) => event.stopPropagation()}
                        >
                            {canImpersonate && (
                                <Form
                                    method="post"
                                    action={orgRoutes.impersonate(
                                        organization.id,
                                    )}
                                    className="inline"
                                >
                                    <ActionIconButton
                                        type="submit"
                                        icon={<LogIn />}
                                        label={
                                            organization.impersonation_blocked_reason
                                                ? `${organization.impersonation_blocked_reason} (${organization.name})`
                                                : `Log in as owner of ${organization.name}`
                                        }
                                        color="brand"
                                        // The endpoint refuses in exactly these
                                        // cases. Disabled here, the reason is
                                        // readable on hover instead of arriving
                                        // as a toast after a dead click.
                                        disabled={
                                            organization.impersonation_blocked_reason !==
                                            null
                                        }
                                    />
                                </Form>
                            )}
                            {canEdit && (
                                <StatusPowerToggle
                                    status={organization.status}
                                    activeLabel={`Suspend ${organization.name}`}
                                    inactiveLabel={`Reactivate ${organization.name}`}
                                    onClick={() =>
                                        setStatusTarget(organization)
                                    }
                                />
                            )}
                            {canEdit && (
                                <ActionIconButton
                                    icon={<SquarePen />}
                                    label={`Edit ${organization.name}`}
                                    color="edit"
                                    onClick={() =>
                                        openRow(organization, 'edit')
                                    }
                                />
                            )}
                            {canDelete && (
                                <ActionIconButton
                                    icon={<Trash2 />}
                                    label={`Delete ${organization.name}`}
                                    color="danger"
                                    disabledReason={
                                        !organization.deletable
                                            ? 'Only its creator or a platform admin can delete this organization.'
                                            : null
                                    }
                                    onClick={() => openDelete(organization)}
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
        canImpersonate,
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

    return (
        <>
            <Head title="Organizations" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {/*
                 * Title and the primary CTA are partners on one line and stay
                 * side by side all the way down to small screens. The heading
                 * component owns its own title/description spacing, so the
                 * description is rendered here rather than inside Heading to
                 * keep the two elements on one baseline.
                 */}
                <div className="flex items-center justify-between gap-3">
                    <div className="min-w-0 flex-1">
                        className="min-w-0 flex-1"
                        <Heading level="h1" title="Organization management" />
                        <p className="mt-1 text-sm text-muted-foreground">
                            Create and manage organizations, their plans and
                            tenancy.
                        </p>
                    </div>
                    {canCreate && (
                        <LabelledIconButton
                            icon={<Plus />}
                            label="New Org"
                            tooltip="Create organisation"
                            color="primary"
                            onClick={() => openCreateSheet()}
                            className="ml-auto max-w-20 sm:max-w-24"
                        />
                    )}
                </div>

                {/*
                 * One card = the table's frame. Search/filters live in a header
                 * band above the rows rather than in their own floating card
                 * (that produced a box-in-box). Export sits here too because it
                 * acts on this table's result set; "New organization" is a
                 * page-level CTA and stays in the page header.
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
                                placeholder="Search name, slug, email..."
                                aria-label="Search organizations"
                                // shadcn Input is bg-transparent, which leaves the
                                // field defined by a 1.2:1 border alone. On a card
                                // surface it needs a fill + a stronger border to be
                                // readable in both schemes.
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
                        pageIds={organizations.data.map(
                            (organization) => organization.id,
                        )}
                        selectedIds={selectedIds}
                        onSelectionChange={setSelectedIds}
                        onDelete={() => setBulkOpen(true)}
                        onClear={() => setSelectedIds([])}
                        canDelete={canDelete}
                        noun="organizations"
                    />
                    <DataTable
                        columns={columns}
                        data={organizations.data}
                        getRowId={(row) => String(row.id)}
                        sorting={sorting}
                        onSortingChange={applySorting}
                        loading={isTableLoading}
                        selectable={canDelete}
                        selectedIds={selectedIds.map(String)}
                        onSelectionChange={(ids) =>
                            setSelectedIds(ids.map(Number))
                        }
                        selectionLabel={(organization) =>
                            `Select organization ${organization.name}`
                        }
                        onRowClick={(organization) =>
                            setOverlayParam('mode', 'view', {
                                keep: {
                                    organization: String(organization.id),
                                },
                            })
                        }
                        empty="No organizations match your filters."
                    />
                </Card>

                <Pagination
                    currentPage={organizations.current_page}
                    lastPage={organizations.last_page}
                    total={organizations.total}
                    label="organizations"
                    onChange={changePage}
                />
            </div>

            <ResponsiveOverlay
                open={isViewOpen && !isDeleteOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        closeRowSheet();
                    }
                }}
                title={viewedOrganization?.name ?? 'Organization'}
                description={
                    !viewedOrganization
                        ? 'This organization is not on the current page of results.'
                        : rowMode === 'edit'
                          ? 'Update this organization.'
                          : 'Details for this organization.'
                }
                footer={
                    rowMode === 'edit' && viewedOrganization ? (
                        <OverlayFooter
                            onCancel={closeRowSheet}
                            actions={[
                                {
                                    label: 'Save changes',
                                    form: 'organization-edit-form',
                                    type: 'submit',
                                },
                            ]}
                        />
                    ) : viewedOrganization ? (
                        <OverlayFooter
                            onCancel={closeRowSheet}
                            actions={[
                                {
                                    label: 'Edit',
                                    tone: 'secondary',
                                    icon: <SquarePen className="size-4" />,
                                    onClick: () =>
                                        openRow(viewedOrganization, 'edit'),
                                    ...(canEdit ? {} : { disabled: true }),
                                },
                                {
                                    label: 'Delete',
                                    tone: 'danger-ghost',
                                    icon: <Trash2 className="size-4" />,
                                    onClick: () =>
                                        openDelete(viewedOrganization),
                                    ...(canDelete ? {} : { disabled: true }),
                                },
                            ]}
                        />
                    ) : null
                }
            >
                {viewedOrganization && rowMode === 'view' && (
                    <OrganizationDetail organization={viewedOrganization} />
                )}

                {viewedOrganization && rowMode === 'edit' && (
                    <Form
                        id="organization-edit-form"
                        method="patch"
                        action={orgRoutes.update(viewedOrganization.id)}
                        onSuccess={() => closeRowSheet()}
                        className="grid gap-3"
                    >
                        <OrganizationFormFields
                            idPrefix="edit"
                            organization={viewedOrganization}
                            plans={plans}
                            errors={errors}
                            showStatus
                        />
                    </Form>
                )}
            </ResponsiveOverlay>

            {canDelete && viewedOrganization && (
                <ConfirmDeleteOverlay
                        requirePassword={false}
                    open={isDeleteOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeRowSheet();
                        }
                    }}
                    action={orgRoutes.destroy(viewedOrganization.id).url}
                    title={`Delete ${viewedOrganization.name}?`}
                    description={
                        <>
                            This soft-deletes{' '}
                            <span className="font-medium">
                                {viewedOrganization.name}
                            </span>
                            . Its tenant, members and records are kept, so it
                            can be restored. Confirm with your password — this
                            cannot be undone.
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
                    payload={{ module: 'organizations', ids: selectedIds }}
                    title={
                        selectedIds.length === 1
                            ? 'Delete this organization?'
                            : `Delete ${selectedIds.length} organizations?`
                    }
                    description="They move to trash, where they can be restored or permanently deleted."
                    submitLabel={
                        selectedIds.length === 1
                            ? 'Delete organization'
                            : `Delete ${selectedIds.length} organizations`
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
                        statusTarget?.status === 'suspended'
                            ? `Reactivate ${statusTarget?.name ?? ''}?`
                            : `Suspend ${statusTarget?.name ?? ''}?`
                    }
                    description={
                        statusTarget?.status === 'suspended'
                            ? 'They will be able to sign in again.'
                            : 'Their members will be signed out of every device and unable to access the platform until reactivated.'
                    }
                    confirmLabel={
                        statusTarget?.status === 'suspended'
                            ? 'Reactivate'
                            : 'Suspend'
                    }
                    onConfirm={() =>
                        statusTarget &&
                        setStatus(
                            statusTarget,
                            statusTarget.status === 'suspended'
                                ? 'active'
                                : 'suspended',
                        )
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
                title="Create organization"
                description="Set up the organization, its subdomain and its owner."
                footer={
                    <OverlayFooter
                        onCancel={() =>
                            setOverlayParam('create', null, { replace: true })
                        }
                        actions={[
                            {
                                label: 'Create',
                                form: 'organization-create-form',
                                type: 'submit',
                            },
                        ]}
                    />
                }
            >
                <Form
                    id="organization-create-form"
                    method="post"
                    action={orgRoutes.store()}
                    onSuccess={() =>
                        setOverlayParam('create', null, { replace: true })
                    }
                    className="grid gap-3"
                >
                    <OrganizationFormFields
                        idPrefix="create"
                        plans={plans}
                        errors={errors}
                    />

                    <div className="grid gap-2">
                        <Label>Owner</Label>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    ownerMode === 'existing'
                                        ? 'default'
                                        : 'outline'
                                }
                                onClick={() => setOwnerMode('existing')}
                            >
                                Existing user
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    ownerMode === 'new' ? 'default' : 'outline'
                                }
                                onClick={() => setOwnerMode('new')}
                            >
                                Create new person &amp; user
                            </Button>
                        </div>
                        <input
                            type="hidden"
                            name="owner_mode"
                            value={ownerMode}
                        />
                    </div>

                    {ownerMode === 'existing' ? (
                        <div className="grid gap-2">
                            <Label htmlFor="create-owner-user">
                                Owner user
                            </Label>
                            {/* Mounted only once the owners prop exists.
                                Radix reads defaultValue on first mount, so a
                                Select rendered while `owners` is undefined
                                locks in an empty default and never pre-selects
                                the first owner when the list arrives. */}
                            {owners ? (
                                <Select
                                    name="owner_user_id"
                                    defaultValue={String(owners[0]?.id ?? '')}
                                >
                                    <SelectTrigger id="create-owner-user">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {owners.map((owner) => (
                                            <SelectItem
                                                key={owner.id}
                                                value={String(owner.id)}
                                            >
                                                {owner.name} ({owner.email})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            ) : (
                                <div
                                    id="create-owner-user"
                                    className="flex h-9 w-full items-center rounded-md border border-input bg-transparent px-3 text-sm text-muted-foreground"
                                >
                                    Loading owners…
                                </div>
                            )}
                            {errors.owner_user_id && (
                                <p className="text-xs text-destructive">
                                    {errors.owner_user_id}
                                </p>
                            )}
                        </div>
                    ) : (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="create-owner-first">
                                    Owner first name
                                </Label>
                                <Input
                                    id="create-owner-first"
                                    name="owner_first_name"
                                    required
                                />
                                {errors.owner_first_name && (
                                    <p className="text-xs text-destructive">
                                        {errors.owner_first_name}
                                    </p>
                                )}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="create-owner-last">
                                    Owner last name
                                </Label>
                                <Input
                                    id="create-owner-last"
                                    name="owner_last_name"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="create-owner-email">
                                    Owner email
                                </Label>
                                <Input
                                    id="create-owner-email"
                                    name="owner_email"
                                    type="email"
                                    required
                                />
                                {errors.owner_email && (
                                    <p className="text-xs text-destructive">
                                        {errors.owner_email}
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                </Form>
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
                total={organizations.total}
                pageCount={organizations.data.length}
                currentPage={organizations.current_page}
                activeFilters={activeFilterSummary}
                columns={[
                    'ID',
                    'Name',
                    'Slug',
                    'Email',
                    'Phone',
                    'Status',
                    'Plan',
                    'Domain',
                    'Users',
                    'Created at',
                ]}
                onExport={runExport}
            />

            <CsvImportSheet
                open={isImportOpen}
                onClose={() =>
                    setOverlayParam('import', null, { replace: true })
                }
                route={orgRoutes.importMethod}
                idPrefix="organizations"
                title="Import organizations"
                description="Upload a CSV to create organizations."
                required={['Name', 'Owner Email']}
                optional={['Email', 'Phone', 'Plan (name or slug)']}
                canImport={canImport}
                buttonLabel="Import"
            />

            <ResponsiveOverlay
                open={isFiltersOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        setOverlayParam('filters', null, {
                            replace: true,
                        });
                    }
                }}
                title="Filters"
                description="Narrow the list of organizations."
                footer={
                    <OverlayFooter
                        onCancel={() =>
                            setOverlayParam('filters', null, { replace: true })
                        }
                        cancelLabel="Close"
                        actions={[
                            {
                                label: 'Clear all',
                                icon: <X className="size-4" />,
                                onClick: () => {
                                    setSearchDraft('');
                                    refetchTable(
                                        {
                                            search: '',
                                            status: '',
                                            sort: sort.column ?? '',
                                            direction: sort.direction,
                                        },
                                        { replace: true },
                                    );
                                    setOverlayParam('filters', null, {
                                        replace: true,
                                    });
                                },
                            },
                        ]}
                    />
                }
            >
                <fieldset className="space-y-3">
                    <legend className="text-sm font-medium">Status</legend>
                    <RadioGroup
                        value={filters.status || 'all'}
                        onValueChange={(value) =>
                            refetchTable(
                                {
                                    search: filters.search,
                                    status: value === 'all' ? '' : value,
                                    sort: sort.column ?? '',
                                    direction: sort.direction,
                                    filters: '1',
                                },
                                { replace: true },
                            )
                        }
                        className="space-y-3"
                    >
                        {[
                            { value: 'all', label: 'Any status' },
                            { value: 'active', label: 'Active' },
                            { value: 'suspended', label: 'Suspended' },
                        ].map((option) => (
                            <div
                                key={option.value}
                                className="flex items-center gap-2"
                            >
                                <RadioGroupItem
                                    id={`status-${option.value}`}
                                    value={option.value}
                                />
                                <Label
                                    htmlFor={`status-${option.value}`}
                                    className="cursor-pointer"
                                >
                                    {option.label}
                                </Label>
                            </div>
                        ))}
                    </RadioGroup>
                </fieldset>
            </ResponsiveOverlay>
        </>
    );
}

OrganizationsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Organizations', href: '/organizations' },
    ],
};

function FieldError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return <p className="text-xs text-destructive">{message}</p>;
}

/**
 * Read-only summary, for the row sheet's default mode.
 */
function OrganizationDetail({
    organization,
}: {
    organization: OrganizationRow;
}) {
    const rows: [string, string | number | null][] = [
        ['Slug', organization.slug],
        ['Email', organization.email],
        ['Phone', organization.phone],
        ['Status', organization.status_label],
        ['Plan', organization.plan],
        ['Domain', organization.domain],
        ['Members', organization.users_count],
        ['Created', organization.created_at],
    ];

    return (
        <dl className="grid grid-cols-3 gap-x-4 gap-y-3 text-sm">
            {rows.map(([label, value]) => (
                <div key={label} className="contents">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="col-span-2 font-medium">
                        {value === null || value === '' ? '—' : value}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * Name, email, phone and plan — the fields the create and edit sheets share.
 *
 * `idPrefix` keeps the ids distinct because both sheets are mounted at once:
 * two elements with `id="name"` would break the `<label htmlFor>` pairing and
 * let a click focus the wrong input.
 *
 * Status is edit-only. Creating an organization always yields an active one,
 * and `StoreOrganizationRequest` has no `status` rule, so rendering the select
 * on create would post a field nothing reads.
 */
function OrganizationFormFields({
    idPrefix,
    organization,
    plans,
    errors,
    showStatus = false,
}: {
    idPrefix: string;
    organization?: OrganizationRow;
    plans: { id: number; name: string; slug: string }[];
    errors: Record<string, string>;
    showStatus?: boolean;
}) {
    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-name`}>Name</Label>
                <Input
                    id={`${idPrefix}-name`}
                    name="name"
                    defaultValue={organization?.name ?? ''}
                    required
                />
                <FieldError message={errors.name} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-email`}>Email</Label>
                <Input
                    id={`${idPrefix}-email`}
                    name="email"
                    type="email"
                    defaultValue={organization?.email ?? ''}
                />
                <FieldError message={errors.email} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-phone`}>Phone</Label>
                <Input
                    id={`${idPrefix}-phone`}
                    name="phone"
                    defaultValue={organization?.phone ?? ''}
                />
                <FieldError message={errors.phone} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-plan`}>Plan</Label>
                <Select
                    name="plan_id"
                    defaultValue={String(
                        organization?.plan_id ?? plans[0]?.id ?? '',
                    )}
                >
                    <SelectTrigger id={`${idPrefix}-plan`}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {plans.map((plan) => (
                            <SelectItem key={plan.id} value={String(plan.id)}>
                                {plan.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <FieldError message={errors.plan_id} />
            </div>

            {showStatus && (
                <div className="grid gap-2">
                    <Label htmlFor={`${idPrefix}-status`}>Status</Label>
                    <Select
                        name="status"
                        defaultValue={organization?.status ?? 'active'}
                    >
                        <SelectTrigger id={`${idPrefix}-status`}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="active">Active</SelectItem>
                            <SelectItem value="suspended">Suspended</SelectItem>
                        </SelectContent>
                    </Select>
                    <FieldError message={errors.status} />
                </div>
            )}
        </>
    );
}
