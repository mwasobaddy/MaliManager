import { Head, router } from '@inertiajs/react';
import { Form, usePage } from '@inertiajs/react';
import type { ColumnDef, SortingState } from '@tanstack/react-table';
import {
    Download,
    ListFilter,
    MoreHorizontal,
    SquarePen,
    Plus,
    Search,
    Tag,
    Trash2,
    Upload,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { ActionIconButton } from '@/components/action-icon-button';
import { BulkDeleteBar } from '@/components/bulk-delete-bar';
import ConfirmDeleteOverlay from '@/components/confirm-delete-overlay';
import { CsvImportSheet, downloadCsv } from '@/components/csv-actions';
import { CsvExportSheet } from '@/components/csv-export-sheet';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import { LabelledIconButton } from '@/components/labelled-icon-button';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { TableOverflowMenu } from '@/components/table-overflow-menu';
import { Badge } from '@/components/ui/badge';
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
import * as typeRoutes from '@/routes/platform/property-types';
import { bulk as trashBulk } from '@/routes/platform/trash';

type PropertyTypeRow = {
    id: number;
    name: string;
    slug: string;
    category: 'residential' | 'commercial';
    category_label: string;
    sort_order: number;
    status: string;
    description: string | null;
    properties_count: number;
    deletable: boolean;
};

type Props = {
    propertyTypes: {
        data: PropertyTypeRow[];
        current_page: number;
        last_page: number;
        total: number;
    };
    counts: { residential: number; commercial: number };
    canCreate: boolean;
    canEdit: boolean;
    canDelete: boolean;
    canImport: boolean;
    canExport: boolean;
};

/** Debounce so a fast typist issues one request, not one per keystroke. */
const SEARCH_DEBOUNCE_MS = 350;

const CATEGORIES = [
    { value: 'residential', label: 'Residential' },
    { value: 'commercial', label: 'Commercial' },
];

/**
 * Read query params off Inertia's page.url, NOT window.location — see the same
 * note on the organizations index.
 */
function useQuery(): URLSearchParams {
    const url = usePage().url;

    return useMemo(() => {
        const index = url.indexOf('?');

        return new URLSearchParams(index === -1 ? '' : url.slice(index));
    }, [url]);
}

export default function PropertyTypesIndex({
    propertyTypes,
    counts,
    canCreate,
    canEdit,
    canDelete,
    canImport,
    canExport,
}: Props) {
    const page = usePage();
    const query = useQuery();
    const errors = (page.props.errors ?? {}) as Record<string, string>;

    const filters = {
        search: query.get('search') ?? '',
        category: query.get('category') ?? '',
    };

    const sort = {
        column: query.get('sort') || null,
        direction: query.get('direction') === 'asc' ? 'asc' : 'desc',
    };

    type RowMode = 'view' | 'edit';
    const requestedMode = query.get('mode');
    const rowMode: RowMode = requestedMode === 'edit' ? 'edit' : 'view';
    const isViewOpen = query.get('id') !== null;
    // Delete is a Modal, not a fourth mode of the row sheet. A destructive gate
    // needs the centred backdrop that blocks the rest of the page, and the
    // sheet's footer is not the place for a password field.
    const isDeleteOpen = requestedMode === 'delete' && isViewOpen;
    const isCreateOpen = query.get('create') === '1';
    const isFiltersOpen =
        query.get('filters') !== null && query.get('filters') !== '';
    const isImportOpen = query.get('import') === '1';
    const isExportOpen = query.get('export') === '1';

    const [isTableLoading, setIsTableLoading] = useState(false);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [isMoreOpen, setIsMoreOpen] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);

    /** Spoken description of the active filters, for the export sheet. */
    const activeFilterSummary =
        [
            filters.search ? 'the search' : '',
            filters.category ? 'the category filter' : '',
        ]
            .filter(Boolean)
            .join(' and ') || null;

    const only = [
        'propertyTypes',
        'counts',
        'canCreate',
        'canEdit',
        'canDelete',
        'canImport',
        'canExport',
    ];

    /** Changes only the URL, never the result set. */
    function navigate(
        params: Record<string, string | number>,
        options?: { replace?: boolean },
    ) {
        router.get(typeRoutes.index().url, params, {
            preserveState: true,
            replace: options?.replace ?? false,
            only,
        });
    }

    function refetchTable(
        params: Record<string, string | number>,
        options?: { replace?: boolean },
    ) {
        setIsTableLoading(true);

        router.get(typeRoutes.index().url, params, {
            preserveState: true,
            replace: options?.replace ?? false,
            only,
            onFinish: () => setIsTableLoading(false),
        });
    }

    function setOverlayParam(
        key: string,
        value: string | null,
        options?: {
            replace?: boolean;
            keep?: Record<string, string>;
        },
    ) {
        navigate(
            {
                search: filters.search,
                category: filters.category,
                sort: sort.column ?? '',
                direction: sort.direction,
                ...(options?.keep ?? {}),
                [key]: value ?? '',
            },
            { replace: options?.replace },
        );
    }

    function closeRowSheet() {
        navigate(
            {
                search: filters.search,
                category: filters.category,
                sort: sort.column ?? '',
                direction: sort.direction,
            },
            { replace: true },
        );
    }

    function openRow(type: PropertyTypeRow, mode: RowMode) {
        setOverlayParam('mode', mode, { keep: { id: String(type.id) } });
    }

    function openDelete(type: PropertyTypeRow) {
        setOverlayParam('mode', 'delete', { keep: { id: String(type.id) } });
    }

    function applySorting(next: SortingState) {
        const first = next[0];

        refetchTable(
            {
                search: filters.search,
                category: filters.category,
                sort: first?.id ?? '',
                direction: first
                    ? first.desc
                        ? 'desc'
                        : 'asc'
                    : sort.direction,
            },
            { replace: true },
        );
    }

    function changePage(nextPage: number) {
        refetchTable(
            {
                search: filters.search,
                category: filters.category,
                sort: sort.column ?? '',
                direction: sort.direction,
                page: nextPage,
            },
            { replace: true },
        );
    }

    function exportParams(scope: 'all' | 'page', columns: string[]) {
        return {
            search: filters.search,
            category: filters.category,
            scope,
            columns,
            ...(scope === 'page' ? { page: propertyTypes.current_page } : {}),
        };
    }

    function runExport(scope: 'all' | 'page', columns: string[]) {
        downloadCsv(
            typeRoutes.exportMethod().url,
            exportParams(scope, columns),
        );
        setOverlayParam('export', null, { replace: true });
    }

    // Selection never outlives the page: a refetch that drops a row also
    // drops its tick, so the bulk payload can only name visible rows.
    useEffect(() => {
        setSelectedIds((current) =>
            current.filter((id) =>
                propertyTypes.data.some((type) => type.id === id),
            ),
        );
    }, [propertyTypes.data]);

    // Live search: local input for responsiveness, debounced server round-trip.
    const [searchDraft, setSearchDraft] = useState(filters.search);
    const firstRender = useRef(true);

    useEffect(() => {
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
                    category: filters.category,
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
    // clearing the search.
    const [serverSearch, setServerSearch] = useState(filters.search);

    if (filters.search !== serverSearch) {
        setServerSearch(filters.search);
        setSearchDraft(filters.search);
    }

    const sorting = useMemo<SortingState>(
        () =>
            sort.column
                ? [{ id: sort.column, desc: sort.direction === 'desc' }]
                : [],
        [sort.column, sort.direction],
    );

    const columns = useMemo<ColumnDef<PropertyTypeRow, unknown>[]>(
        () => [
            {
                id: 'name',
                accessorKey: 'name',
                header: 'Type',
                cell: ({ row }) => (
                    <div className="flex items-center gap-2">
                        <Tag className="size-4 shrink-0 text-muted-foreground" />
                        <span className="font-medium">{row.original.name}</span>
                    </div>
                ),
            },
            {
                id: 'category',
                accessorKey: 'category',
                header: 'Category',
                cell: ({ row }) => (
                    <Badge
                        variant={
                            row.original.category === 'commercial'
                                ? 'info'
                                : 'success'
                        }
                    >
                        {row.original.category_label}
                    </Badge>
                ),
            },
            {
                id: 'properties_count',
                meta: { hideBelow: 'md' },
                accessorKey: 'properties_count',
                header: 'In use',
                cell: ({ row }) => (
                    <span className="text-xs tabular-nums">
                        {row.original.properties_count}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => {
                    const type = row.original;

                    return (
                        <div
                            className="flex justify-end gap-1.5"
                            onClick={(event) => event.stopPropagation()}
                        >
                            <ActionIconButton
                                icon={<SquarePen />}
                                label={`Edit ${type.name}`}
                                color="edit"
                                disabled={!canEdit}
                                onClick={() => openRow(type, 'edit')}
                            />
                            <ActionIconButton
                                icon={<Trash2 />}
                                label={`Delete ${type.name}`}
                                color="danger"
                                disabled={!canDelete}
                                disabledReason={
                                    !type.deletable
                                        ? 'Only its creator or a platform admin can delete this property type.'
                                        : null
                                }
                                onClick={() => openDelete(type)}
                            />
                        </div>
                    );
                },
            },
        ],
        // `openRow` is redefined every render, so including it would rebuild the
        // columns on every keystroke in the search box.
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [canEdit, canDelete],
    );

    const viewedType = isViewOpen
        ? propertyTypes.data.find((type) => type.id === Number(query.get('id')))
        : undefined;

    return (
        <>
            <Head title="Property types" />

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex items-center justify-between gap-3">
                    <Heading
                        className="min-w-0 flex-1"
                        level="h1"
                        title="Property types"
                        description="The labels you can apply to a property, grouped as residential or commercial."
                    />
                    {canCreate && (
                        <LabelledIconButton
                            icon={<Plus />}
                            label="New type"
                            tooltip="Create property type"
                            color="primary"
                            onClick={() => setOverlayParam('create', '1')}
                            className="ml-auto max-w-20 sm:max-w-24"
                        />
                    )}
                </div>

                <div className="flex flex-wrap gap-2 text-sm">
                    <Pill label="Residential" value={counts.residential} />
                    <Pill label="Commercial" value={counts.commercial} />
                    <Pill label="Total" value={propertyTypes.total} />
                </div>

                <Card className="gap-0 py-0">
                    <div className="flex flex-wrap items-center gap-2 border-b border-border-strong p-4">
                        <div className="relative min-w-56 flex-1">
                            <Search className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                            <Input
                                value={searchDraft}
                                onChange={(event) =>
                                    setSearchDraft(event.target.value)
                                }
                                placeholder="Search property types..."
                                aria-label="Search property types"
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
                        pageIds={propertyTypes.data.map((type) => type.id)}
                        selectedIds={selectedIds}
                        onSelectionChange={setSelectedIds}
                        onDelete={() => setBulkOpen(true)}
                        onClear={() => setSelectedIds([])}
                        canDelete={canDelete}
                        noun="property types"
                    />

                    <DataTable
                        columns={columns}
                        data={propertyTypes.data}
                        getRowId={(row) => String(row.id)}
                        sorting={sorting}
                        onSortingChange={applySorting}
                        loading={isTableLoading}
                        selectable={canDelete}
                        selectedIds={selectedIds.map(String)}
                        onSelectionChange={(ids) =>
                            setSelectedIds(ids.map(Number))
                        }
                        selectionLabel={(type) =>
                            `Select property type ${type.name}`
                        }
                        onRowClick={(type) => openRow(type, 'view')}
                        empty="No property types match your filters."
                    />
                </Card>

                <Pagination
                    currentPage={propertyTypes.current_page}
                    lastPage={propertyTypes.last_page}
                    total={propertyTypes.total}
                    label="types"
                    onChange={changePage}
                />
            </div>

            {/* Create and Edit share one sheet: the same three fields, the same
                interaction. A centred modal is reserved for delete. */}
            <ResponsiveOverlay
                open={isCreateOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        setOverlayParam('create', null, { replace: true });
                    }
                }}
                title="Create property type"
                description="A label you can apply to a property."
                footer={
                    <OverlayFooter
                        onCancel={() =>
                            setOverlayParam('create', null, { replace: true })
                        }
                        actions={[
                            {
                                label: 'Create type',
                                form: 'property-type-create-form',
                                type: 'submit',
                            },
                        ]}
                    />
                }
            >
                <Form
                    id="property-type-create-form"
                    method="post"
                    action={typeRoutes.store()}
                    onSuccess={() =>
                        setOverlayParam('create', null, { replace: true })
                    }
                    className="grid gap-3 py-2"
                >
                    <PropertyTypeFields idPrefix="create" errors={errors} />
                </Form>
            </ResponsiveOverlay>

            <ResponsiveOverlay
                open={isViewOpen && !isDeleteOpen && viewedType !== undefined}
                onOpenChange={(open) => {
                    if (!open) {
                        closeRowSheet();
                    }
                }}
                title={viewedType?.name ?? 'Property type'}
                description={
                    !viewedType
                        ? 'This type is not on the current page of results.'
                        : rowMode === 'edit'
                          ? 'Rename it, recategorise it, or reorder it.'
                          : 'Details for this type.'
                }
                footer={
                    rowMode === 'edit' && viewedType ? (
                        <OverlayFooter
                            onCancel={closeRowSheet}
                            actions={[
                                {
                                    label: 'Save changes',
                                    form: 'property-type-edit-form',
                                    type: 'submit',
                                },
                            ]}
                        />
                    ) : viewedType ? (
                        <OverlayFooter
                            onCancel={closeRowSheet}
                            actions={[
                                {
                                    label: 'Edit',
                                    tone: 'secondary',
                                    icon: <SquarePen className="size-4" />,
                                    onClick: () => openRow(viewedType, 'edit'),
                                    ...(canEdit ? {} : { disabled: true }),
                                },
                                {
                                    label: 'Delete',
                                    tone: 'danger-ghost',
                                    icon: <Trash2 className="size-4" />,
                                    onClick: () => openDelete(viewedType),
                                    ...(canDelete ? {} : { disabled: true }),
                                },
                            ]}
                        />
                    ) : null
                }
            >
                {viewedType && rowMode === 'view' && (
                    <PropertyTypeDetail type={viewedType} />
                )}

                {viewedType && rowMode === 'edit' && (
                    <Form
                        key={viewedType.id}
                        id="property-type-edit-form"
                        method="patch"
                        action={typeRoutes.update({
                            propertyType: viewedType.id,
                        })}
                        onSuccess={() => closeRowSheet()}
                        className="grid gap-3 py-2"
                    >
                        <PropertyTypeFields
                            idPrefix="edit"
                            type={viewedType}
                            errors={errors}
                        />
                    </Form>
                )}
            </ResponsiveOverlay>

            {canDelete && viewedType && (
                <ConfirmDeleteOverlay
                        requirePassword={false}
                    open={isDeleteOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeRowSheet();
                        }
                    }}
                    action={
                        typeRoutes.destroy({ propertyType: viewedType.id }).url
                    }
                    title={`Delete ${viewedType.name}?`}
                    description={
                        viewedType.properties_count > 0
                            ? `${viewedType.properties_count} ${
                                  viewedType.properties_count === 1
                                      ? 'property uses'
                                      : 'properties use'
                              } it. They are kept and simply lose their type. Confirm with your password — this cannot be undone.`
                            : 'No properties use it. Confirm with your password — this cannot be undone.'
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
                    payload={{
                        module: 'property-types',
                        ids: selectedIds,
                    }}
                    title={
                        selectedIds.length === 1
                            ? 'Delete this property type?'
                            : `Delete ${selectedIds.length} property types?`
                    }
                    description="They move to trash, where they can be restored or permanently deleted."
                    submitLabel={
                        selectedIds.length === 1
                            ? 'Delete property type'
                            : `Delete ${selectedIds.length} property types`
                    }
                    processingLabel="Deleting…"
                    onSuccess={() => {
                        setSelectedIds([]);
                        setBulkOpen(false);
                    }}
                />
            )}

            <ResponsiveOverlay
                open={isFiltersOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        setOverlayParam('filters', null, { replace: true });
                    }
                }}
                title="Filters"
                description="Narrow the list of property types."
                footer={
                    <OverlayFooter
                        onCancel={() =>
                            setOverlayParam('filters', null, { replace: true })
                        }
                        cancelLabel="Close"
                        actions={[
                            {
                                label: 'Clear all',
                                onClick: () => {
                                    setSearchDraft('');
                                    refetchTable(
                                        {
                                            search: '',
                                            category: '',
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
                <fieldset className="space-y-3 py-2">
                    <legend className="text-sm font-medium">Category</legend>
                    <RadioGroup
                        value={filters.category || 'all'}
                        onValueChange={(value) =>
                            refetchTable(
                                {
                                    search: filters.search,
                                    category: value === 'all' ? '' : value,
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
                            {
                                value: 'all',
                                label: 'Residential and commercial',
                            },
                            ...CATEGORIES,
                        ].map((option) => (
                            <div
                                key={option.value}
                                className="flex items-center gap-2"
                            >
                                <RadioGroupItem
                                    id={`type-category-${option.value}`}
                                    value={option.value}
                                />
                                <Label
                                    htmlFor={`type-category-${option.value}`}
                                    className="cursor-pointer"
                                >
                                    {option.label}
                                </Label>
                            </div>
                        ))}
                    </RadioGroup>
                </fieldset>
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
                total={propertyTypes.total}
                pageCount={propertyTypes.data.length}
                currentPage={propertyTypes.current_page}
                activeFilters={activeFilterSummary}
                columns={[
                    'Name',
                    'Category',
                    'Properties in use',
                    'Description',
                ]}
                onExport={runExport}
            />

            <CsvImportSheet
                open={isImportOpen}
                onClose={() =>
                    setOverlayParam('import', null, { replace: true })
                }
                route={typeRoutes.importMethod}
                idPrefix="property-types"
                title="Import property types"
                description="Upload a CSV to add types to the platform catalog."
                required={['Name']}
                optional={['Category', 'Status']}
                canImport={canImport}
                buttonLabel="Import types"
            />
        </>
    );
}

function Pill({ label, value }: { label: string; value: number }) {
    return (
        <span className="flex items-center gap-2 rounded-md border border-border-strong bg-background px-3 py-1.5">
            <span className="text-muted-foreground">{label}</span>
            <span className="font-medium tabular-nums">{value}</span>
        </span>
    );
}

function FieldError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return <p className="text-xs text-destructive">{message}</p>;
}

/** Read-only summary, for the row sheet's default mode. */
function PropertyTypeDetail({ type }: { type: PropertyTypeRow }) {
    const rows: [string, string][] = [
        ['Name', type.name],
        ['Category', type.category_label],
        ['Slug', type.slug],
        [
            'In use',
            `${type.properties_count} propert${type.properties_count === 1 ? 'y' : 'ies'}`,
        ],
    ];

    return (
        <dl className="grid gap-3 py-2 text-sm">
            {rows.map(([label, value]) => (
                <div key={label} className="grid grid-cols-[7rem_1fr] gap-2">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="min-w-0 break-words">{value}</dd>
                </div>
            ))}
            {type.description && (
                <div className="grid grid-cols-[7rem_1fr] gap-2">
                    <dt className="text-muted-foreground">Description</dt>
                    <dd className="min-w-0 break-words">{type.description}</dd>
                </div>
            )}
        </dl>
    );
}

/**
 * Name, category, description and display order — shared by create and edit.
 *
 * `idPrefix` keeps the two sheets' ids distinct: both can be mounted at once,
 * and duplicate ids would break the `<label htmlFor>` pairing.
 */
function PropertyTypeFields({
    idPrefix,
    type,
    errors,
}: {
    idPrefix: string;
    type?: PropertyTypeRow;
    errors: Record<string, string>;
}) {
    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-name`}>Name</Label>
                <Input
                    id={`${idPrefix}-name`}
                    name="name"
                    defaultValue={type?.name ?? ''}
                    placeholder="Serviced Apartment"
                    required
                />
                <FieldError message={errors.name} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-category`}>Category</Label>
                <Select
                    name="category"
                    defaultValue={type?.category ?? 'residential'}
                >
                    <SelectTrigger id={`${idPrefix}-category`}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {CATEGORIES.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <FieldError message={errors.category} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-description`}>
                    Description (optional)
                </Label>
                <Input
                    id={`${idPrefix}-description`}
                    name="description"
                    defaultValue={type?.description ?? ''}
                />
                <FieldError message={errors.description} />
            </div>
        </>
    );
}

PropertyTypesIndex.layout = {
    breadcrumbs: [{ title: 'Settings' }, { title: 'Property types' }],
};
