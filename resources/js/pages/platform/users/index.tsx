import { Form, Head, router, usePage } from '@inertiajs/react';
import type { ColumnDef, SortingState } from '@tanstack/react-table';
import {
    Download,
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
import { CsvImportSheet, downloadCsv } from '@/components/csv-actions';
import { CsvExportSheet } from '@/components/csv-export-sheet';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import { LabelledIconButton } from '@/components/labelled-icon-button';
import { OverlayFooter } from '@/components/overlay-footer';
import { PasswordConfirmDialog } from '@/components/password-confirm-dialog';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { StatusPowerToggle, StatusIcon } from '@/components/status-cell';
import type { StatusTone } from '@/components/status-cell';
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
import { bulk as trashBulk } from '@/routes/platform/trash';
import * as usersRoutes from '@/routes/platform/users';

type PersonRow = {
    id: number;
    first_name: string | null;
    last_name: string | null;
    email: string | null;
    phone: string | null;
    national_id: string | null;
    gender: string | null;
    status: string;
};

type UserRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    status: string;
    roles: { id: number; name: string }[];
    person?: PersonRow | null;
    created_at?: string | null;
    deletable: boolean;
};

type RowMode = 'view' | 'edit' | 'delete';

const FIELD_LABELS: Record<string, string> = {
    first_name: 'First name',
    last_name: 'Last name',
    email: 'Email',
    phone: 'Phone',
    national_id: 'National ID',
};

type Props = {
    users: {
        data: UserRow[];
        current_page: number;
        last_page: number;
        total: number;
    };
    /** Row the URL points at when it is not on the current page. */
    focusedUser?: UserRow | null;
    filters: { search: string; status: string; role: string };
    sort: { column: string | null; direction: 'asc' | 'desc' };
    platformRoles: { value: string; label: string }[];
};

const STATUS_TONES: Record<string, StatusTone> = {
    active: 'success',
    inactive: 'muted',
    suspended: 'danger',
};

/** Debounce so a fast typist issues one request, not one per keystroke. */
const SEARCH_DEBOUNCE_MS = 350;

export default function UsersIndex({
    users,
    focusedUser,
    filters,
    sort,
    platformRoles,
}: Props) {
    const page = usePage();
    const permissions = (page.props.auth?.permissions ?? []) as string[];
    const canCreate = permissions.includes('user.create');
    const canEdit = permissions.includes('user.edit');
    const canDelete = permissions.includes('user.delete');
    const canExport = permissions.includes('user.export');
    const canImport = permissions.includes('user.import');

    const [isTableLoading, setIsTableLoading] = useState(false);
    const [sorting, setSorting] = useState<SortingState>(
        sort.column
            ? [{ id: sort.column, desc: sort.direction === 'desc' }]
            : [],
    );

    // Read the overlay state from the URL rather than component state, so the
    // sheet survives Back/Forward and can be deep-linked.
    const query = useMemo(() => {
        const index = page.url.indexOf('?');

        return new URLSearchParams(index === -1 ? '' : page.url.slice(index));
    }, [page.url]);

    const viewedId = Number(query.get('user'));
    const isViewOpen = Number.isFinite(viewedId) && viewedId > 0;
    const viewedUser = isViewOpen
        ? (users.data.find((user) => user.id === viewedId) ?? focusedUser)
        : undefined;

    const rowMode = (query.get('mode') as RowMode | null) ?? 'view';
    const isCreateOpen = query.get('create') === '1';
    const isImportOpen = query.get('import') === '1';
    /** Spoken description of the active filters, for the export sheet. */
    const activeFilterSummary =
        [
            filters.search ? 'the search' : '',
            filters.status ? 'the status filter' : '',
            filters.role ? 'the role filter' : '',
        ]
            .filter(Boolean)
            .join(' and ') || null;

    const isExportOpen = query.get('export') === '1';

    // `query.has()` is true even for an empty value, and closing navigates to
    // `filters=` — so comparing against '' is what actually closes the sheet.
    const isFiltersOpen =
        query.get('filters') !== null && query.get('filters') !== '';

    const [deleteTarget, setDeleteTarget] = useState<UserRow | null>(null);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [suspending, setSuspending] = useState(false);
    const [suspendTarget, setSuspendTarget] = useState<UserRow | null>(null);
    const [isMoreOpen, setIsMoreOpen] = useState(false);

    // Selection never outlives the page: a refetch that drops a row also
    // drops its tick, so the bulk payload can only name visible rows.
    useEffect(() => {
        setSelectedIds((current) =>
            current.filter((id) => users.data.some((user) => user.id === id)),
        );
    }, [users.data]);

    const errors = (page.props.errors ?? {}) as Record<string, string>;

    /**
     * Changes only the URL, never the result set — opening or closing a sheet.
     * No prop is requested because nothing on the page changes with the URL.
     */
    function navigate(
        params: Record<string, string | number>,
        options?: { replace?: boolean },
    ) {
        router.get(usersRoutes.index().url, params, {
            preserveState: true,
            replace: options?.replace ?? false,
            only: ['users', 'focusedUser', 'filters', 'sort'],
        });
    }

    /**
     * Replaces the visible rows, so the table shows a skeleton while in flight.
     * `only` keeps this off props the table does not read.
     */
    function refetchTable(
        params: Record<string, string | number>,
        options?: { replace?: boolean },
    ) {
        setIsTableLoading(true);

        router.get(usersRoutes.index().url, params, {
            preserveState: true,
            replace: options?.replace ?? false,
            only: ['users', 'focusedUser', 'filters', 'sort'],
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
                status: filters.status,
                role: filters.role,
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
                status: filters.status,
                role: filters.role,
                sort: sort.column ?? '',
                direction: sort.direction,
            },
            { replace: true },
        );
    }

    // A plain <a download> would not carry the session cookie and fetch()
    // would force us to hand-save a blob, so export is a hidden form GET.
    /**
     * The filters the export has to carry. Reusing them is the point: "Export
     * all" must mean "everything the table is showing", not "everything".
     */
    function exportParams(scope: 'all' | 'page', columns: string[]) {
        return {
            search: filters.search,
            status: filters.status,
            role: filters.role,
            sort: sort.column ?? '',
            direction: sort.direction,
            scope,
            columns,
            ...(scope === 'page' ? { page: users.current_page } : {}),
        };
    }

    function runExport(scope: 'all' | 'page', columns: string[]) {
        downloadCsv(
            usersRoutes.exportMethod().url,
            exportParams(scope, columns),
        );
        setOverlayParam('export', null, { replace: true });
    }

    function openRow(user: UserRow, mode: RowMode) {
        setOverlayParam('mode', mode, { keep: { user: String(user.id) } });
    }

    function changePage(nextPage: number) {
        refetchTable({
            search: filters.search,
            status: filters.status,
            role: filters.role,
            sort: sort.column ?? '',
            direction: sort.direction,
            page: nextPage,
        });
    }

    function applySorting(next: SortingState) {
        setSorting(next);
        const first = next[0];
        refetchTable(
            {
                search: filters.search,
                status: filters.status,
                role: filters.role,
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
                    role: filters.role,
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
    // is React's documented pattern for derived-from-props state.
    const [serverSearch, setServerSearch] = useState(filters.search);

    if (filters.search !== serverSearch) {
        setServerSearch(filters.search);
        setSearchDraft(filters.search);
    }

    function confirmToggleStatus() {
        if (!suspendTarget) {
            return;
        }

        setSuspending(true);
        router.patch(
            usersRoutes.status(suspendTarget.id),
            {
                status:
                    suspendTarget.status === 'active' ? 'suspended' : 'active',
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSuspending(false);
                    setSuspendTarget(null);
                },
            },
        );
    }

    const columns = useMemo<ColumnDef<UserRow, unknown>[]>(() => {
        const cells: ColumnDef<UserRow, unknown>[] = [
            {
                id: 'name',
                accessorKey: 'name',
                header: 'User',
                cell: ({ row }) => (
                    <div className="flex items-center gap-2">
                        <div className="min-w-0">
                            <div className="truncate font-medium">
                                {row.original.name}
                            </div>
                            {row.original.person && (
                                <div className="truncate text-xs text-muted-foreground">
                                    {[
                                        row.original.person.first_name,
                                        row.original.person.last_name,
                                    ]
                                        .filter(Boolean)
                                        .join(' ') || '—'}
                                </div>
                            )}
                        </div>
                    </div>
                ),
            },
            {
                id: 'email',
                meta: { hideBelow: 'md' },
                accessorKey: 'email',
                header: 'Email',
                cell: ({ row }) => (
                    <span className="block truncate">{row.original.email}</span>
                ),
            },
            {
                id: 'roles',
                meta: { hideBelow: 'md' },
                header: 'Roles',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="flex flex-wrap gap-1">
                        {row.original.roles.length === 0 && (
                            <span className="text-muted-foreground">—</span>
                        )}
                        {row.original.roles.map((role) => (
                            <Badge key={role.id} variant="secondary">
                                {role.name}
                            </Badge>
                        ))}
                    </div>
                ),
            },
            {
                id: 'status',
                accessorKey: 'status',
                header: 'Status',
                meta: { align: 'center' },
                cell: ({ row }) => {
                    const status = row.original.status;

                    return (
                        <StatusIcon
                            tone={STATUS_TONES[status] ?? 'muted'}
                            label={status}
                        />
                    );
                },
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                meta: { align: 'right' },
                cell: ({ row }) => {
                    const user = row.original;

                    return (
                        <div
                            className="flex justify-end gap-1"
                            onClick={(event) => event.stopPropagation()}
                        >
                            {canEdit && (
                                <>
                                    <StatusPowerToggle
                                        status={user.status}
                                        activeLabel={`Suspend ${user.name}`}
                                        inactiveLabel={`Reactivate ${user.name}`}
                                        onClick={() => setSuspendTarget(user)}
                                    />
                                    <ActionIconButton
                                        icon={<SquarePen />}
                                        label={`Edit ${user.name}`}
                                        color="edit"
                                        onClick={() => openRow(user, 'edit')}
                                    />
                                </>
                            )}
                            {canDelete && (
                                <ActionIconButton
                                    icon={<Trash2 />}
                                    label={`Delete ${user.name}`}
                                    color="danger"
                                    disabledReason={
                                        !user.deletable
                                            ? 'Only its creator or a platform admin can delete this user.'
                                            : null
                                    }
                                    onClick={() => setDeleteTarget(user)}
                                />
                            )}
                        </div>
                    );
                },
            },
        ];

        return cells;
    }, [canEdit, canDelete]);

    return (
        <>
            <Head title="Users" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex items-center justify-between gap-3">
                    <Heading
                        className="min-w-0 flex-1"
                        level="h1"
                        title="User management"
                        description="Create and manage people and their user accounts."
                    />
                    {canCreate && (
                        <LabelledIconButton
                            icon={<Plus />}
                            label="New user"
                            tooltip="Create user"
                            color="primary"
                            onClick={() => setOverlayParam('create', '1')}
                            className="ml-auto max-w-20 sm:max-w-24"
                        />
                    )}
                </div>

                {/*
                 * One card = the table's frame. Search/filters live in a header
                 * band above the rows rather than in their own floating card
                 * (that produced a box-in-box). Export sits here too because it
                 * acts on this table's result set; "New user" is a page-level
                 * CTA and stays in the page header.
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
                                placeholder="Search name, email, phone..."
                                aria-label="Search users"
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
                        pageIds={users.data.map((user) => user.id)}
                        selectedIds={selectedIds}
                        onSelectionChange={setSelectedIds}
                        onDelete={() => setBulkOpen(true)}
                        onClear={() => setSelectedIds([])}
                        canDelete={canDelete}
                        noun="users"
                    />
                    <DataTable
                        columns={columns}
                        data={users.data}
                        getRowId={(row) => String(row.id)}
                        sorting={sorting}
                        onSortingChange={applySorting}
                        loading={isTableLoading}
                        selectable={canDelete}
                        selectedIds={selectedIds.map(String)}
                        onSelectionChange={(ids) =>
                            setSelectedIds(ids.map(Number))
                        }
                        selectionLabel={(user) => `Select user ${user.name}`}
                        onRowClick={(user) => openRow(user, 'view')}
                        empty="No users match your filters."
                    />
                </Card>

                <Pagination
                    currentPage={users.current_page}
                    lastPage={users.last_page}
                    total={users.total}
                    label="users"
                    onChange={changePage}
                />
            </div>

            <ResponsiveOverlay
                open={isViewOpen && viewedUser !== undefined}
                onOpenChange={(open) => {
                    if (!open) {
                        closeRowSheet();
                    }
                }}
                title={viewedUser?.name ?? 'User'}
                description={
                    !viewedUser
                        ? 'This user is not on the current page of results.'
                        : rowMode === 'delete'
                          ? 'This soft-deletes the account. Its records are kept.'
                          : rowMode === 'edit'
                            ? 'Update the person, the account and their roles.'
                            : 'Details for this user.'
                }
                footer={
                    rowMode === 'delete' && viewedUser ? (
                        <OverlayFooter
                            onCancel={closeRowSheet}
                            actions={[
                                {
                                    label: 'Delete account',
                                    tone: 'danger',
                                    icon: <Trash2 className="size-4" />,
                                    onClick: () => {
                                        setDeleteTarget(viewedUser);
                                        closeRowSheet();
                                    },
                                },
                            ]}
                        />
                    ) : rowMode === 'edit' && viewedUser ? (
                        <OverlayFooter
                            onCancel={closeRowSheet}
                            actions={[
                                {
                                    label: 'Save changes',
                                    form: 'user-edit-form',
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
                                    onClick: () => openRow(viewedUser!, 'edit'),
                                    ...(canEdit ? {} : { disabled: true }),
                                },
                            ]}
                        />
                    )
                }
            >
                {viewedUser &&
                    (rowMode === 'edit' ? (
                        <Form
                            id="user-edit-form"
                            method="patch"
                            action={usersRoutes.update(viewedUser.id)}
                            onSuccess={() => closeRowSheet()}
                            className="grid gap-3 py-2"
                        >
                            <UserFormFields
                                idPrefix="edit"
                                user={viewedUser}
                                platformRoles={platformRoles}
                                errors={errors}
                            />
                        </Form>
                    ) : (
                        <UserDetail user={viewedUser} />
                    ))}
            </ResponsiveOverlay>

            <ResponsiveOverlay
                open={
                    query.get('filters') !== null && query.get('filters') !== ''
                }
                onOpenChange={(open) => {
                    if (!open) {
                        setOverlayParam('filters', null, { replace: true });
                    }
                }}
                title="Filters"
                description="Narrow the list of users."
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
                                    refetchTable({
                                        search: '',
                                        status: '',
                                        role: '',
                                        sort: sort.column ?? '',
                                        direction: sort.direction,
                                    });
                                    setOverlayParam('filters', null, {
                                        replace: true,
                                    });
                                },
                            },
                        ]}
                    />
                }
            >
                <div className="grid gap-4 py-2">
                    <fieldset className="grid gap-2">
                        <legend className="text-sm font-medium">Status</legend>
                        {/* Same reasoning as the role filter: three options
                            plus "any" is a radio group, not a dropdown. */}
                        <RadioGroup
                            value={filters.status || 'any'}
                            onValueChange={(value) =>
                                refetchTable(
                                    {
                                        search: filters.search,
                                        status: value === 'any' ? '' : value,
                                        role: filters.role,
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
                                ['suspended', 'Suspended'],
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

                    <fieldset className="grid gap-2">
                        <legend className="text-sm font-medium">
                            Platform roles
                        </legend>
                        {/* Radix Select reserves the empty value for the
                            placeholder, so "Any role" is not expressible as an
                            item. A RadioGroup has no such reservation. */}
                        <RadioGroup
                            value={filters.role || 'all'}
                            onValueChange={(value) =>
                                refetchTable(
                                    {
                                        search: filters.search,
                                        status: filters.status,
                                        role: value === 'all' ? '' : value,
                                        sort: sort.column ?? '',
                                        direction: sort.direction,
                                        filters: '1',
                                    },
                                    { replace: true },
                                )
                            }
                            className="grid gap-2"
                        >
                            <div className="flex items-center gap-2">
                                <RadioGroupItem
                                    id="filter-role-all"
                                    value="all"
                                />
                                <Label
                                    htmlFor="filter-role-all"
                                    className="cursor-pointer"
                                >
                                    Any role
                                </Label>
                            </div>
                            {platformRoles.map((role) => (
                                <div
                                    key={role.value}
                                    className="flex items-center gap-2"
                                >
                                    <RadioGroupItem
                                        id={`filter-role-${role.value}`}
                                        value={role.value}
                                    />
                                    <Label
                                        htmlFor={`filter-role-${role.value}`}
                                        className="cursor-pointer"
                                    >
                                        {role.label}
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
                            placeholder="Name, email, phone..."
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
                total={users.total}
                pageCount={users.data.length}
                currentPage={users.current_page}
                activeFilters={activeFilterSummary}
                columns={[
                    'ID',
                    'First name',
                    'Last name',
                    'Email',
                    'Phone',
                    'Status',
                    'Roles',
                    'Created at',
                ]}
                onExport={runExport}
            />

            <CsvImportSheet
                open={isImportOpen}
                onClose={() =>
                    setOverlayParam('import', null, { replace: true })
                }
                route={usersRoutes.importMethod}
                idPrefix="users"
                title="Import users"
                description="Upload a CSV to create users."
                required={['First Name', 'Email']}
                optional={[
                    'Last Name',
                    'Phone',
                    'National ID',
                    'Gender',
                    'Status',
                    'Roles (pipe-separated)',
                ]}
                canImport={canImport}
                buttonLabel="Import"
            />

            <ResponsiveOverlay
                open={isCreateOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        setOverlayParam('create', null, { replace: true });
                    }
                }}
                title="Create user"
                description="Set up the person, their account and their platform roles."
                footer={
                    <OverlayFooter
                        onCancel={() =>
                            setOverlayParam('create', null, { replace: true })
                        }
                        actions={[
                            {
                                label: 'Create user',
                                form: 'user-create-form',
                                type: 'submit',
                            },
                        ]}
                    />
                }
            >
                <Form
                    id="user-create-form"
                    method="post"
                    action={usersRoutes.store()}
                    onSuccess={() =>
                        setOverlayParam('create', null, { replace: true })
                    }
                    className="grid gap-3 py-2"
                >
                    <UserFormFields
                        idPrefix="create"
                        platformRoles={platformRoles}
                        errors={errors}
                    />
                </Form>
            </ResponsiveOverlay>

            <PasswordConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleteTarget(null);
                    }
                }}
                formAction={usersRoutes.destroy.form(deleteTarget?.id ?? 0)}
                title={`Delete ${deleteTarget?.email ?? ''}?`}
                description="This soft-deletes the user account. Please enter your password to confirm."
            />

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
                    payload={{ module: 'users', ids: selectedIds }}
                    title={
                        selectedIds.length === 1
                            ? 'Delete this user?'
                            : `Delete ${selectedIds.length} users?`
                    }
                    description="They move to trash, where they can be restored or permanently deleted."
                    submitLabel={
                        selectedIds.length === 1
                            ? 'Delete user'
                            : `Delete ${selectedIds.length} users`
                    }
                    processingLabel="Deleting…"
                    onSuccess={() => {
                        setSelectedIds([]);
                        setBulkOpen(false);
                    }}
                />
            )}

            <ResponsiveOverlay
                open={suspendTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setSuspendTarget(null);
                    }
                }}
                title={
                    suspendTarget?.status === 'active'
                        ? 'Suspend user?'
                        : 'Activate user?'
                }
                description={
                    suspendTarget?.status === 'active'
                        ? `Suspend ${suspendTarget?.email ?? ''}? They will be signed out of every device and unable to access the platform until reactivated.`
                        : `Reactivate ${suspendTarget?.email ?? ''}? They will be able to sign in again.`
                }
                footer={
                    <OverlayFooter
                        onCancel={() => setSuspendTarget(null)}
                        actions={[
                            {
                                label:
                                    suspendTarget?.status === 'active'
                                        ? 'Suspend'
                                        : 'Activate',
                                // Suspending locks people out, so it takes the
                                // danger colour; reactivating restores access
                                // and is an ordinary confirmation.
                                tone:
                                    suspendTarget?.status === 'active'
                                        ? 'danger'
                                        : 'primary',
                                disabled: suspending,
                                onClick: confirmToggleStatus,
                            },
                        ]}
                    />
                }
            >
                <div className="py-2" />
            </ResponsiveOverlay>
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Users', href: '/users' },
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
function UserDetail({ user }: { user: UserRow }) {
    const rows: [string, string][] = [
        ['Email', user.email],
        ['Phone', user.phone ?? '—'],
        ['Status', user.status],
        [
            'Roles',
            user.roles.length > 0
                ? user.roles.map((role) => role.name).join(', ')
                : '—',
        ],
        [
            'Person',
            user.person
                ? [user.person.first_name, user.person.last_name]
                      .filter(Boolean)
                      .join(' ') || '—'
                : '—',
        ],
        ['National ID', user.person?.national_id ?? '—'],
        ['Created', user.created_at ?? '—'],
    ];

    return (
        <dl className="grid gap-3 py-2 text-sm">
            {rows.map(([label, value]) => (
                <div key={label} className="grid grid-cols-[7rem_1fr] gap-2">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="min-w-0 break-words">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * The person, account and role fields the create and edit sheets share.
 *
 * `idPrefix` keeps the ids distinct because both sheets can be mounted at once;
 * two elements sharing `id="email"` would break the `<label htmlFor>` pairing
 * and let a click focus the wrong input.
 */
function UserFormFields({
    idPrefix,
    user,
    platformRoles,
    errors,
}: {
    idPrefix: string;
    /** Absent on create, which has nothing to prefill from. */
    user?: UserRow;
    platformRoles: { value: string; label: string }[];
    errors: Record<string, string>;
}) {
    const personFields = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'national_id',
    ] as const;

    // On edit, email lives on the user row and the rest on the person; create
    // has neither, so fall back to an empty input.
    const existing = (field: (typeof personFields)[number]): string => {
        const fromPerson = user?.person?.[
            field as keyof NonNullable<UserRow['person']>
        ] as string | null | undefined;

        return fromPerson ?? (field === 'email' ? user?.email : null) ?? '';
    };

    return (
        <>
            {personFields.map((field) => (
                <div key={field} className="grid gap-2">
                    <Label htmlFor={`${idPrefix}-${field}`}>
                        {FIELD_LABELS[field]}
                    </Label>
                    <Input
                        id={`${idPrefix}-${field}`}
                        name={field}
                        defaultValue={existing(field)}
                        required={field === 'first_name' || field === 'email'}
                    />
                    <FieldError message={errors[field]} />
                </div>
            ))}

            <div className="grid gap-2">
                <Label htmlFor={`${idPrefix}-status`}>Status</Label>
                <Select name="status" defaultValue={user?.status ?? 'active'}>
                    <SelectTrigger id={`${idPrefix}-status`}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="active">Active</SelectItem>
                        <SelectItem value="inactive">Inactive</SelectItem>
                        <SelectItem value="suspended">Suspended</SelectItem>
                    </SelectContent>
                </Select>
                <FieldError message={errors.status} />
            </div>

            <div className="grid gap-2">
                <Label>Platform roles</Label>
                <RadioGroup
                    name="roles"
                    defaultValue={
                        user?.roles.map((r) => r.name).join(',') ?? ''
                    }
                    className="grid gap-2"
                >
                    {platformRoles.map((role) => (
                        <div
                            key={role.value}
                            className="flex items-center gap-2"
                        >
                            <RadioGroupItem
                                id={`${idPrefix}-role-${role.value}`}
                                value={role.value}
                            />
                            <Label
                                htmlFor={`${idPrefix}-role-${role.value}`}
                                className="cursor-pointer"
                            >
                                {role.label}
                            </Label>
                        </div>
                    ))}
                </RadioGroup>
                {/*
                  The radio group posts one selected value; the server expects an
                  array. A hidden input carries the selection alongside it, and
                  carries the empty string when nothing is picked so the server
                  sees "no roles" rather than a missing field.
                */}
                <input
                    type="hidden"
                    name="roles[]"
                    value={user ? user.roles.map((r) => r.name).join(',') : ''}
                    readOnly
                />
                <FieldError message={errors.roles} />
            </div>
        </>
    );
}
