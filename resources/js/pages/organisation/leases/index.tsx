import { Form, Head, Link, router } from '@inertiajs/react';
import { usePage } from '@inertiajs/react';
import type { ColumnDef, SortingState } from '@tanstack/react-table';
import {
    Check,
    ChevronRight,
    Download,
    FileText,
    ListFilter,
    MoreHorizontal,
    Plus,
    Power,
    Printer,
    Search,
    Send,
    Sparkles,
    SquarePen,
    Trash2,
    Zap,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { ActionIconButton } from '@/components/action-icon-button';
import ConfirmDeleteOverlay from '@/components/confirm-delete-overlay';
import { downloadCsv } from '@/components/csv-actions';
import { CsvExportSheet } from '@/components/csv-export-sheet';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import PasswordInput from '@/components/password-input';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { TableOverflowMenu } from '@/components/table-overflow-menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatMoney } from '@/lib/format-money';
import { index as depositRefundsIndex } from '@/routes/tenant/deposit-refunds';
import { page as draftingPage } from '@/routes/tenant/drafting';
import {
    amendRent as amendLeaseRent,
    end as endLease,
    index as leasesIndex,
    exportMethod as exportLeases,
    remind as remindLease,
    remindBulk as remindBulkLeases,
    renewalSuggestion,
    schedulePdf as leaseSchedulePdf,
} from '@/routes/tenant/leases';
import {
    bulkStore as bulkStoreExtra,
    destroy as destroyExtra,
    store as storeExtra,
    update as updateExtra,
} from '@/routes/tenant/leases/additional-charges';
import { store as storeUtilityBill } from '@/routes/tenant/leases/utility-bill';
import { acknowledge as acknowledgeMoveOut } from '@/routes/tenant/move-out-notices';
import { agreement as agreementPrintRoute } from '@/routes/tenant/occupants';
import { index as propertiesIndex } from '@/routes/tenant/properties';

type UtilityBreakdownLine = {
    charge_id: number;
    name: string;
    kind: string;
    detail: string;
    amount: string;
    absorbed: string;
    last_reading: string | null;
    last_read_on: string | null;
};

type AdditionalChargeLine = {
    extra_id: number;
    name: string;
    kind: string;
    detail: string;
    amount: string;
};

type UtilityBreakdown = {
    lines: UtilityBreakdownLine[];
    extra_lines: AdditionalChargeLine[];
    metered: string;
    fixed: string;
    shared: string;
    extras: string;
    total: string;
};

type LeaseExtra = {
    id: number;
    name: string;
    kind: string;
    kind_label: string;
    amount: string;
    currency: string;
    gl_code: string | null;
    is_active: boolean;
};

type RentHistoryLine = {
    id: number;
    effective_date: string;
    amount: string;
};

type LeaseRow = {
    id: number;
    occupant_id: number;
    occupant_name: string;
    unit_name: string | null;
    rent_amount: string | null;
    rent_frequency: string | null;
    currency: string | null;
    deposit: string | null;
    starts_at: string | null;
    ends_at: string | null;
    status: string;
    is_active: boolean;
    property_name?: string | null;
    expiring_soon?: boolean;
    outstanding: string;
    /** Utility extras inside the outstanding balance. */
    expected_utility: string;
    is_overdue: boolean;
    days_overdue: number;
    last_reminded_ago: string | null;
    has_agreement_text: boolean;
    has_agreement_document: boolean;
    /** Payable total: rent, utilities and lease extras. Rows carry the headline. */
    utilities_total: string;
    /** Line-by-line breakdown; present only on the server-resolved record. */
    utility_breakdown: UtilityBreakdown | null;
    /** Free-form extras on this lease; present only on the server record. */
    additional_charges: LeaseExtra[];
    /** Dated rent history; present only on the server record. */
    rent_history: RentHistoryLine[];
    /** Scheduled annual increment, if any; the renewal dialog previews it. */
    rent_increment_schedule: {
        annual_percent: number;
        effective_date: string;
    } | null;
    /** Computed "rent becomes X from date Y", null when unscheduled. */
    increment_preview: {
        amount: string;
        effective_date: string;
        annual_percent: number;
    } | null;
    /** Deposit-refund state; present only on the server record. */
    refund_state?: 'none' | 'open' | 'missing';
    /** Pending move-out notice, if any; present only on the server record. */
    move_out_notice?: {
        id: number;
        move_out_date: string;
        note: string | null;
        created_at: string | null;
    } | null;
};

type Props = {
    leases: {
        data: LeaseRow[];
        current_page: number;
        last_page: number;
        total: number;
        links?: unknown;
    };
    focusedLease: LeaseRow | null;
    /** Occupied leases in this property: the bill-splitting denominator. */
    occupied_leases_count: number;
    filters: {
        search: string;
        status: string;
        expiring: boolean;
        overdue: boolean;
    };
};

/** Debounce so a fast typist issues one request, not one per keystroke. */
const SEARCH_DEBOUNCE_MS = 350;

export default function LeasesIndex({
    leases,
    focusedLease,
    occupied_leases_count,
}: Props) {
    const { context } = usePage().props;
    const propertySlug = context?.property?.slug ?? '';
    const permissions = context?.permissions ?? [];
    const canEndLease = permissions.includes('lease.delete');
    const canRemind = permissions.includes('lease.manage');
    const canAmendRent = permissions.includes('lease.manage');
    const aiEnabled = usePage().props.auth?.ai_enabled ?? false;

    const [selected, setSelected] = useState<number[]>([]);
    const [passwordError, setPasswordError] = useState('');
    const { query, setOverlayParam } = useOverlayParam();
    const [isTableLoading, setIsTableLoading] = useState(false);
    const [isMoreOpen, setIsMoreOpen] = useState(false);

    const filters = {
        search: query.get('search') ?? '',
        status: query.get('status') ?? '',
        expiring: query.get('expiring') === '1',
        overdue: query.get('overdue') === '1',
    };

    const sort = {
        column: query.get('sort') || null,
        direction: query.get('direction') === 'asc' ? 'asc' : 'desc',
    };

    const isFiltersOpen =
        query.get('filters') !== null && query.get('filters') !== '';
    const isExportOpen =
        query.get('export') !== null && query.get('export') !== '';

    // Both dialogs are addressed by the URL so they survive reloads and Back
    // closes them — never useState. A view-sheet deep link resolves
    // server-side, so rows off the current page fall back to focusedLease
    // rather than a stale row.
    const dialogLeaseId = Number(query.get('lease'));
    const dialogLease =
        Number.isFinite(dialogLeaseId) && dialogLeaseId > 0
            ? focusedLease?.id === dialogLeaseId
                ? focusedLease
                : (leases.data.find((lease) => lease.id === dialogLeaseId) ??
                  null)
            : null;
    const endTarget = query.get('dialog') === 'end-lease' ? dialogLease : null;
    const suggestTarget =
        query.get('dialog') === 'suggest' ? dialogLease : null;

    // The record is a sheet on this page, so the id travels in the URL and
    // the server resolves it into `focusedLease`. Falling back to the
    // visible rows keeps opening from the list a single request.
    const viewedLeaseId = Number(query.get('lease'));
    const isViewOpen = query.get('mode') === 'view' && viewedLeaseId > 0;
    const viewedLease = isViewOpen
        ? (focusedLease ??
          leases.data.find((lease) => lease.id === viewedLeaseId) ??
          null)
        : null;

    const [suggestion, setSuggestion] = useState<{
        suggested_rent: number;
        reasoning: string | null;
    } | null>(null);
    const [suggestBusy, setSuggestBusy] = useState(false);

    function openLeaseDialog(lease: LeaseRow, dialog: 'end-lease' | 'suggest') {
        setPasswordError('');
        setOverlayParam('dialog', dialog, {
            keep: { lease: String(lease.id) },
        });
    }

    function closeLeaseDialog() {
        setOverlayParam('dialog', null, {
            replace: true,
            keep: { lease: '' },
        });
    }

    function openView(lease: LeaseRow) {
        setOverlayParam('mode', 'view', {
            only: ['leases', 'focusedLease'],
            keep: { lease: String(lease.id) },
        });
    }

    function closeView() {
        setOverlayParam('mode', null, {
            replace: true,
            only: ['leases'],
            keep: { lease: '' },
        });
    }

    // Free-form extras on the viewed lease: the view sheet lists them and
    // these sheets add, edit and delete — the same URL-addressed pattern as
    // the dialog above, so Back closes them and reloads keep them.
    const canManageExtras = permissions.includes('lease.manage');
    const canAcknowledgeMoveOut = permissions.includes('lease.manage');
    const extraParam = query.get('extra');
    const isExtraCreateOpen = extraParam === 'new';
    const extraId = Number(extraParam);
    const editExtra =
        Number.isFinite(extraId) && extraId > 0
            ? (viewedLease?.additional_charges.find(
                  (extra) => extra.id === extraId,
              ) ?? null)
            : null;
    const isExtraEditOpen = editExtra !== null;
    const [deleteExtra, setDeleteExtra] = useState<LeaseExtra | null>(null);

    const [extraKind, setExtraKind] = useState<'fixed' | 'one_time'>('fixed');
    const [extraCurrency, setExtraCurrency] = useState('KES');
    const [extraIsActive, setExtraIsActive] = useState(true);

    function resetExtraForm() {
        setExtraKind('fixed');
        setExtraCurrency(viewedLease?.currency ?? 'KES');
        setExtraIsActive(true);
    }

    function seedExtraForm(extra: LeaseExtra) {
        setExtraKind(extra.kind === 'one_time' ? 'one_time' : 'fixed');
        setExtraCurrency(extra.currency);
        setExtraIsActive(extra.is_active);
    }

    function openExtraCreate() {
        resetExtraForm();
        setOverlayParam('extra', 'new');
    }

    // Row-level shortcut into the same sheet: one navigation sets the view
    // lease and the extra overlay together, so opening from the list costs
    // a single request and Back still closes both.
    function openExtraCreateFor(lease: LeaseRow) {
        resetExtraForm();
        setOverlayParam('mode', 'view', {
            only: ['leases', 'focusedLease'],
            keep: { lease: String(lease.id), extra: 'new' },
        });
    }

    function openExtraEdit(extra: LeaseExtra) {
        seedExtraForm(extra);
        setOverlayParam('extra', String(extra.id), {
            only: ['leases', 'focusedLease'],
        });
    }

    function closeExtraSheets() {
        setDeleteExtra(null);
        setOverlayParam('extra', null, {
            replace: true,
            only: ['leases', 'focusedLease'],
        });
    }

    // Bulk extras: one fee posted to every selected lease (the fence levy
    // every tenancy owes), in one step instead of one sheet per lease.
    // Ended leases are skipped server-side and counted in the toast.
    const isBulkExtraOpen = query.get('bulkExtra') === 'new';
    const [bulkExtraKind, setBulkExtraKind] = useState<'fixed' | 'one_time'>(
        'fixed',
    );
    const [bulkExtraCurrency, setBulkExtraCurrency] = useState('KES');

    function openBulkExtraCreate() {
        setBulkExtraKind('fixed');
        setBulkExtraCurrency('KES');
        setOverlayParam('bulkExtra', 'new');
    }

    // Utility bill: one total split equally across every occupied lease,
    // posted as one-time extras. Vacant units bill nobody.
    const isUtilityBillOpen = query.get('utilityBill') === 'new';
    const [utilityBillCurrency, setUtilityBillCurrency] = useState('KES');

    function openUtilityBillCreate() {
        setUtilityBillCurrency('KES');
        setOverlayParam('utilityBill', 'new');
    }

    function closeUtilityBillSheet() {
        setOverlayParam('utilityBill', null, {
            replace: true,
            only: ['leases', 'focusedLease'],
        });
    }

    function closeBulkExtraSheet() {
        setOverlayParam('bulkExtra', null, {
            replace: true,
            only: ['leases', 'focusedLease'],
        });
    }

    // Dated rent amendments on the viewed lease: the sheet posts the new
    // rate and its first day, history keeps every rate, and arrears price
    // each period at the rate in effect. Same URL-addressed pattern, so
    // Back closes the sheet.
    const isAmendOpen = query.get('amend') === '1' && viewedLease !== null;

    function openAmendRent() {
        setOverlayParam('amend', '1');
    }

    function closeAmendSheet() {
        setOverlayParam('amend', null, {
            replace: true,
            only: ['leases', 'focusedLease'],
        });
    }

    function extraFields(
        errors: Record<string, string>,
        idPrefix: string,
        mode: 'create' | 'edit',
    ) {
        return (
            <>
                <div className="grid gap-2">
                    <Label htmlFor={`${idPrefix}-name`}>Charge name</Label>
                    <Input
                        id={`${idPrefix}-name`}
                        name="name"
                        placeholder="Parking"
                        defaultValue={
                            mode === 'edit' ? (editExtra?.name ?? '') : ''
                        }
                    />
                    <InputError message={errors.name} />
                </div>

                {mode === 'create' ? (
                    <fieldset className="space-y-3">
                        <legend className="text-sm font-medium">
                            Billing type
                        </legend>
                        <input type="hidden" name="kind" value={extraKind} />
                        <RadioGroup
                            value={extraKind}
                            onValueChange={(value) =>
                                setExtraKind(value as 'fixed' | 'one_time')
                            }
                            className="space-y-3"
                        >
                            {(
                                [
                                    [
                                        'fixed',
                                        'Every period',
                                        'A flat amount every period.',
                                    ],
                                    [
                                        'one_time',
                                        'One-time',
                                        'Billed once against the next invoice, then done.',
                                    ],
                                ] as [string, string, string][]
                            ).map(([value, label, hint]) => (
                                <div
                                    key={value}
                                    className="flex items-start gap-2"
                                >
                                    <RadioGroupItem
                                        id={`${idPrefix}-kind-${value}`}
                                        value={value}
                                        className="mt-0.5"
                                    />
                                    <div className="grid gap-0.5">
                                        <Label
                                            htmlFor={`${idPrefix}-kind-${value}`}
                                            className="cursor-pointer"
                                        >
                                            {label}
                                        </Label>
                                        <p className="text-xs text-muted-foreground">
                                            {hint}
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </RadioGroup>
                        <InputError message={errors.kind} />
                    </fieldset>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {editExtra?.kind_label} — the billing type cannot change
                        after creation.
                    </p>
                )}

                <div className="grid grid-cols-2 gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor={`${idPrefix}-amount`}>
                            Amount ({extraCurrency})
                        </Label>
                        <Input
                            id={`${idPrefix}-amount`}
                            name="amount"
                            type="number"
                            inputMode="decimal"
                            step="0.01"
                            min="0"
                            placeholder="2000.00"
                            defaultValue={
                                mode === 'edit' ? (editExtra?.amount ?? '') : ''
                            }
                        />
                        <InputError message={errors.amount} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`${idPrefix}-currency`}>Currency</Label>
                        <input
                            type="hidden"
                            name="currency"
                            value={extraCurrency}
                        />
                        <Select
                            value={extraCurrency}
                            onValueChange={setExtraCurrency}
                        >
                            <SelectTrigger
                                id={`${idPrefix}-currency`}
                                className="w-full"
                            >
                                <SelectValue placeholder="Select currency" />
                            </SelectTrigger>
                            <SelectContent>
                                {['KES', 'USD', 'EUR', 'GBP'].map((value) => (
                                    <SelectItem key={value} value={value}>
                                        {value}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.currency} />
                    </div>
                </div>

                <Collapsible className="group/collapsible">
                    <CollapsibleTrigger asChild>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="justify-start gap-1 px-0 text-muted-foreground"
                        >
                            <ChevronRight className="size-4 transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                            Accounting (optional)
                        </Button>
                    </CollapsibleTrigger>
                    <CollapsibleContent className="grid gap-2 pt-2">
                        <Label htmlFor={`${idPrefix}-gl-code`}>
                            Accounting code
                        </Label>
                        <Input
                            id={`${idPrefix}-gl-code`}
                            name="gl_code"
                            placeholder="4100-parking"
                            maxLength={32}
                            defaultValue={
                                mode === 'edit'
                                    ? (editExtra?.gl_code ?? '')
                                    : ''
                            }
                        />
                        <InputError message={errors.gl_code} />
                    </CollapsibleContent>
                </Collapsible>

                {mode === 'edit' && (
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id={`${idPrefix}-is-active`}
                            checked={extraIsActive}
                            onCheckedChange={(checked) =>
                                setExtraIsActive(checked === true)
                            }
                        />
                        <input
                            type="hidden"
                            name="is_active"
                            value={extraIsActive ? '1' : ''}
                        />
                        <Label
                            htmlFor={`${idPrefix}-is-active`}
                            className="cursor-pointer text-sm"
                        >
                            Active — inactive extras stop billing but keep their
                            history
                        </Label>
                    </div>
                )}
            </>
        );
    }

    const passwordInput = useRef<HTMLInputElement>(null);

    const only = ['leases'];

    function tableParams(params: Record<string, string | number | boolean>) {
        return {
            search: filters.search,
            status: filters.status,
            expiring: filters.expiring ? '1' : '',
            overdue: filters.overdue ? '1' : '',
            sort: sort.column ?? '',
            direction: sort.direction,
            ...params,
        };
    }

    function refetchTable(
        params: Record<string, string | number | boolean>,
        options?: { replace?: boolean },
    ) {
        setIsTableLoading(true);

        router.get(
            leasesIndex.url({ property: propertySlug }, { query: params }),
            {},
            {
                preserveState: true,
                replace: options?.replace ?? false,
                only,
                onFinish: () => setIsTableLoading(false),
            },
        );
    }

    function applySorting(next: SortingState) {
        const first = next[0];

        refetchTable(
            tableParams({
                sort: first?.id ?? '',
                direction: first
                    ? first.desc
                        ? 'desc'
                        : 'asc'
                    : sort.direction,
            }),
            { replace: true },
        );
    }

    function changePage(nextPage: number) {
        refetchTable(tableParams({ page: nextPage }));
    }

    function applyFilters(params: Record<string, string | number | boolean>) {
        refetchTable(tableParams({ ...params, filters: '1' }), {
            replace: true,
        });
    }

    function clearFilters() {
        setSearchDraft('');
        refetchTable(
            tableParams({
                search: '',
                status: '',
                expiring: '',
                overdue: '',
                filters: '',
            }),
            { replace: true },
        );
    }

    // Live search: local input for responsiveness, debounced server round-trip.
    const [searchDraft, setSearchDraft] = useState(filters.search);
    const [serverSearch, setServerSearch] = useState(filters.search);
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
            refetchTable(tableParams({ search: searchDraft }), {
                replace: true,
            });
        }, SEARCH_DEBOUNCE_MS);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [searchDraft]);

    if (filters.search !== serverSearch) {
        setServerSearch(filters.search);
        setSearchDraft(filters.search);
    }

    // Selection never outlives the page: a refetch that drops a row also
    // drops its tick, so reminders can only name visible overdue leases.
    useEffect(() => {
        setSelected((current) =>
            current.filter((id) =>
                leases.data.some((lease) => lease.id === id),
            ),
        );
    }, [leases.data]);

    const sorting = useMemo<SortingState>(
        () =>
            sort.column
                ? [{ id: sort.column, desc: sort.direction === 'desc' }]
                : [],
        [sort.column, sort.direction],
    );

    const fetchSuggestion = () => {
        if (!suggestTarget) {
            return;
        }

        const csrf =
            document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
                ?.content ?? '';

        setSuggestBusy(true);

        fetch(
            renewalSuggestion({
                property: propertySlug,
                lease: suggestTarget.id,
            }).url,
            { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } },
        )
            .then(async (response) => response.json())
            .then((data) => setSuggestion(data.error ? null : data))
            .finally(() => setSuggestBusy(false));
    };

    const submitEndLease = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!endTarget) {
            return;
        }

        const password = String(
            new FormData(event.currentTarget).get('password') ?? '',
        );

        router.post(
            endLease({
                property: propertySlug,
                lease: endTarget.id,
            }).url,
            { password },
            {
                preserveScroll: true,
                onSuccess: () => closeLeaseDialog(),
                onError: (errors) => {
                    setPasswordError(errors.password ?? '');
                    passwordInput.current?.focus();
                },
            },
        );
    };

    const sendReminder = (lease: LeaseRow) => {
        router.post(
            remindLease({
                property: propertySlug,
                lease: lease.id,
            }).url,
            {},
            { preserveScroll: true },
        );
    };

    const sendReminderFromView = (lease: LeaseRow) => {
        // Close on success, not alongside: the POST redirects back to this
        // same URL, which would otherwise win the race and reopen the sheet.
        router.post(
            remindLease({
                property: propertySlug,
                lease: lease.id,
            }).url,
            {},
            { preserveScroll: true, onSuccess: () => closeView() },
        );
    };

    const endLeaseFromView = (lease: LeaseRow) => {
        setPasswordError('');
        setOverlayParam('mode', null, {
            replace: true,
            only: ['leases'],
            keep: { lease: String(lease.id), dialog: 'end-lease' },
        });
    };

    const suggestFromView = (lease: LeaseRow) => {
        setSuggestion(null);
        setOverlayParam('mode', null, {
            replace: true,
            only: ['leases'],
            keep: { lease: String(lease.id), dialog: 'suggest' },
        });
    };

    const toggleSelected = (id: number) => {
        setSelected((prev) =>
            prev.includes(id)
                ? prev.filter((selectedId) => selectedId !== id)
                : [...prev, id],
        );
    };

    const sendBulkReminders = () => {
        router.post(
            remindBulkLeases({
                property: propertySlug,
            }).url,
            { lease_ids: selected },
            {
                preserveScroll: true,
                onSuccess: () => setSelected([]),
            },
        );
    };

    /** Spoken description of the active filters, for the export sheet. */
    const activeFilterSummary =
        [
            filters.search ? `"${filters.search}"` : '',
            filters.status ? `status ${filters.status}` : '',
            filters.overdue ? 'overdue only' : '',
            filters.expiring ? 'expiring soon only' : '',
        ]
            .filter(Boolean)
            .join(' and ') || null;

    /**
     * The filters the export has to carry. Reusing them is the point:
     * "Export all" must mean "everything the table is showing", not
     * "everything".
     */
    function exportParams(scope: 'all' | 'page', columns: string[]) {
        return {
            search: filters.search,
            status: filters.status,
            expiring: filters.expiring ? '1' : '',
            overdue: filters.overdue ? '1' : '',
            sort: sort.column ?? '',
            direction: sort.direction,
            scope,
            columns,
            ...(scope === 'page' ? { page: leases.current_page } : {}),
        };
    }

    function runExport(scope: 'all' | 'page', columns: string[]) {
        downloadCsv(
            exportLeases({ property: propertySlug }).url,
            exportParams(scope, columns),
        );
        setOverlayParam('export', null, { replace: true });
    }

    const statusBadges = (lease: LeaseRow) => (
        <>
            <Badge
                variant={
                    lease.status === 'active'
                        ? 'success'
                        : lease.status === 'pending'
                          ? 'warning'
                          : 'neutral'
                }
                className="capitalize"
            >
                {lease.status}
            </Badge>
            {lease.expiring_soon && (
                <Badge className="ml-1 bg-status-warning-bg text-status-warning-fg">
                    Expiring soon
                </Badge>
            )}
            {lease.is_overdue && (
                <Badge variant="danger" className="ml-1">
                    Overdue
                    {lease.days_overdue > 0 ? ` ${lease.days_overdue}d` : ''}
                </Badge>
            )}
        </>
    );

    // Plain const, not memoized: the cells call overlay openers that close
    // over the current URL, and a stale memo would navigate with yesterday's
    // filters. Eighteen rows re-render cheaply; correctness first.
    const columns: ColumnDef<LeaseRow, unknown>[] = [
        {
            id: 'select',
            header: () => <span className="sr-only">Select</span>,
            enableSorting: false,
            cell: ({ row }) => (
                <div onClick={(event) => event.stopPropagation()}>
                    <Checkbox
                        checked={selected.includes(row.original.id)}
                        disabled={!row.original.is_overdue}
                        onCheckedChange={() => toggleSelected(row.original.id)}
                        aria-label={`Select ${row.original.occupant_name || 'lease'} for reminders`}
                    />
                </div>
            ),
        },
        {
            id: 'unit',
            accessorKey: 'unit_name',
            header: 'Unit',
            cell: ({ row }) => (
                <span className="font-medium">
                    {row.original.unit_name ?? '—'}
                </span>
            ),
        },
        {
            id: 'occupant',
            accessorKey: 'occupant_name',
            header: 'Occupant',
            cell: ({ row }) => <span>{row.original.occupant_name}</span>,
        },
        {
            id: 'rent',
            accessorKey: 'rent_amount',
            header: 'Rent',
            cell: ({ row }) => (
                <span>
                    {formatMoney(
                        row.original.rent_amount,
                        row.original.currency,
                    )}
                </span>
            ),
        },
        {
            id: 'balance',
            header: 'Balance',
            enableSorting: false,
            cell: ({ row }) => (
                <span className="tabular-nums">
                    {row.original.outstanding !== '0.00'
                        ? formatMoney(
                              row.original.outstanding,
                              row.original.currency,
                          )
                        : '—'}
                    {row.original.expected_utility !== '0.00' &&
                        row.original.expected_utility !== undefined && (
                            <span
                                className="block text-xs text-muted-foreground"
                                title="Utility extras inside this balance"
                            >
                                incl.{' '}
                                {formatMoney(
                                    row.original.expected_utility,
                                    row.original.currency,
                                )}{' '}
                                utilities
                            </span>
                        )}
                </span>
            ),
        },
        {
            id: 'total',
            header: 'Total',
            enableSorting: false,
            cell: ({ row }) => (
                <span className="font-medium tabular-nums">
                    {formatMoney(
                        row.original.utilities_total,
                        row.original.currency,
                    )}
                </span>
            ),
        },
        {
            id: 'start',
            accessorKey: 'starts_at',
            header: 'Start',
            cell: ({ row }) => <span>{row.original.starts_at ?? '—'}</span>,
        },
        {
            id: 'end',
            accessorKey: 'ends_at',
            header: 'End',
            cell: ({ row }) => <span>{row.original.ends_at ?? '—'}</span>,
        },
        {
            id: 'status',
            accessorKey: 'status',
            header: 'Status',
            cell: ({ row }) => statusBadges(row.original),
        },
        {
            id: 'actions',
            header: 'Actions',
            enableSorting: false,
            meta: { align: 'right' },
            cell: ({ row }) => {
                const lease = row.original;

                return (
                    <div
                        className="flex justify-end gap-1"
                        onClick={(event) => event.stopPropagation()}
                    >
                        {canRemind && lease.is_overdue && (
                            <div className="flex flex-col items-end gap-0.5">
                                <ActionIconButton
                                    icon={<Send />}
                                    label={`Remind ${lease.occupant_name ?? 'occupant'} about overdue rent`}
                                    color="teal"
                                    onClick={() => sendReminder(lease)}
                                />
                                {lease.last_reminded_ago && (
                                    <span className="pr-2 text-xs text-muted-foreground">
                                        Reminded {lease.last_reminded_ago}
                                    </span>
                                )}
                            </div>
                        )}
                        {canManageExtras && (
                            <ActionIconButton
                                icon={<Plus />}
                                label={`Add charge to ${lease.occupant_name ?? 'occupant'}'s lease`}
                                color="gray"
                                onClick={() => openExtraCreateFor(lease)}
                            />
                        )}
                        {lease.expiring_soon && (
                            <ActionIconButton
                                asChild
                                label="Draft renewal letter"
                                color="default"
                            >
                                <a
                                    href={`${draftingPage().url}?${new URLSearchParams(
                                        {
                                            type: 'lease_expiry_notice',
                                            tenant_name:
                                                lease.occupant_name ?? '',
                                            expiry_date: lease.ends_at ?? '',
                                        },
                                    )}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    data-test={`draft-renewal-${lease.id}`}
                                >
                                    <FileText />
                                </a>
                            </ActionIconButton>
                        )}
                        {(lease.has_agreement_text ||
                            lease.has_agreement_document) && (
                            <ActionIconButton
                                asChild
                                label="View agreement"
                                color="view"
                            >
                                <a
                                    href={
                                        agreementPrintRoute({
                                            property: propertySlug,
                                            occupant: lease.occupant_id,
                                        }).url
                                    }
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    data-test={`agreement-${lease.id}`}
                                >
                                    <Printer />
                                </a>
                            </ActionIconButton>
                        )}
                        {lease.expiring_soon && aiEnabled && (
                            <ActionIconButton
                                icon={<Sparkles />}
                                label="Suggest renewal rent"
                                color="brand"
                                onClick={() => {
                                    openLeaseDialog(lease, 'suggest');
                                    setSuggestion(null);
                                }}
                            />
                        )}
                        {canEndLease && lease.is_active && (
                            <ActionIconButton
                                icon={<Power />}
                                label={`End lease for ${lease.occupant_name ?? 'occupant'}`}
                                color="danger"
                                onClick={() =>
                                    openLeaseDialog(lease, 'end-lease')
                                }
                            />
                        )}
                    </div>
                );
            },
        },
    ];

    return (
        <>
            <Head title="Leases" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        className="min-w-0 flex-1"
                        level="h1"
                        title="Leases"
                        description="Every lease in this property, with printable agreements."
                    />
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
                                placeholder="Search occupant or unit..."
                                aria-label="Search leases"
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
                            <ActionIconButton
                                icon={<Download />}
                                label="Export"
                                color="teal"
                                className="coarse:min-h-9 coarse:min-w-9"
                                onClick={() => setOverlayParam('export', '1')}
                            />
                            {canManageExtras && (
                                <ActionIconButton
                                    icon={<Zap />}
                                    label="Add utility bill"
                                    color="teal"
                                    className="coarse:min-h-9 coarse:min-w-9"
                                    onClick={openUtilityBillCreate}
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

                    {canRemind && selected.length > 0 && (
                        <div className="flex flex-wrap items-center gap-3 border-b border-border-strong px-4 py-3">
                            <p className="text-sm text-muted-foreground">
                                {selected.length}{' '}
                                {selected.length === 1 ? 'lease' : 'leases'}{' '}
                                selected
                            </p>
                            <Button size="sm" onClick={sendBulkReminders}>
                                Send reminders
                            </Button>
                            {canManageExtras && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={openBulkExtraCreate}
                                >
                                    <Plus className="size-4" />
                                    Add charge
                                </Button>
                            )}
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => setSelected([])}
                            >
                                Clear
                            </Button>
                        </div>
                    )}

                    <DataTable
                        columns={columns}
                        data={leases.data}
                        getRowId={(row) => String(row.id)}
                        sorting={sorting}
                        onSortingChange={applySorting}
                        loading={isTableLoading}
                        onRowClick={(lease) => openView(lease)}
                        empty="No leases match your filters."
                    />
                </Card>

                <Pagination
                    currentPage={leases.current_page}
                    lastPage={leases.last_page}
                    total={leases.total}
                    label="leases"
                    onChange={changePage}
                />
            </div>

            <TableOverflowMenu
                open={isMoreOpen}
                onOpenChange={setIsMoreOpen}
                actions={[
                    {
                        icon: <ListFilter />,
                        label: 'Filters',
                        onSelect: () => setOverlayParam('filters', '1'),
                    },
                    {
                        icon: <Download />,
                        label: 'Export',
                        onSelect: () => setOverlayParam('export', '1'),
                    },
                ]}
            />

            <ResponsiveOverlay
                open={isFiltersOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        setOverlayParam('filters', null, { replace: true });
                    }
                }}
                title="Filters"
                description="Narrow the list of leases."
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
                                    clearFilters();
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
                    <fieldset className="space-y-3">
                        <legend className="text-sm font-medium">Status</legend>
                        <RadioGroup
                            value={filters.status || 'active'}
                            onValueChange={(value) =>
                                applyFilters({
                                    status: value === 'all' ? 'all' : value,
                                })
                            }
                            className="space-y-3"
                        >
                            {[
                                { value: 'all', label: 'Any status' },
                                { value: 'active', label: 'Active' },
                                { value: 'pending', label: 'Pending' },
                                {
                                    value: 'ended',
                                    label: 'Archived (ended)',
                                },
                            ].map((option) => (
                                <div
                                    key={option.value}
                                    className="flex items-center gap-2"
                                >
                                    <RadioGroupItem
                                        id={`lease-status-${option.value}`}
                                        value={option.value}
                                    />
                                    <Label
                                        htmlFor={`lease-status-${option.value}`}
                                        className="cursor-pointer"
                                    >
                                        {option.label}
                                    </Label>
                                </div>
                            ))}
                        </RadioGroup>
                    </fieldset>

                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="lease-filter-overdue"
                            checked={filters.overdue}
                            onCheckedChange={(checked) =>
                                applyFilters({
                                    overdue: checked ? '1' : '',
                                    ...(checked ? { status: 'active' } : {}),
                                })
                            }
                        />
                        <Label
                            htmlFor="lease-filter-overdue"
                            className="cursor-pointer text-sm"
                        >
                            Overdue only
                        </Label>
                    </div>

                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="lease-filter-expiring"
                            checked={filters.expiring}
                            onCheckedChange={(checked) =>
                                applyFilters({
                                    expiring: checked ? '1' : '',
                                    ...(checked ? { status: 'active' } : {}),
                                })
                            }
                        />
                        <Label
                            htmlFor="lease-filter-expiring"
                            className="cursor-pointer text-sm"
                        >
                            Expiring soon only
                        </Label>
                    </div>
                </div>
            </ResponsiveOverlay>

            <CsvExportSheet
                open={isExportOpen}
                onClose={() =>
                    setOverlayParam('export', null, { replace: true })
                }
                canExport={canRemind}
                total={leases.total}
                pageCount={leases.data.length}
                currentPage={leases.current_page}
                activeFilters={activeFilterSummary}
                columns={[
                    'ID',
                    'Unit',
                    'Occupant',
                    'Rent amount',
                    'Currency',
                    'Outstanding',
                    'Start',
                    'End',
                    'Status',
                ]}
                onExport={runExport}
            />

            {viewedLease && (
                <ResponsiveOverlay
                    open={isViewOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeView();
                        }
                    }}
                    title={`Lease for ${viewedLease.occupant_name || 'occupant'}`}
                    description={`${viewedLease.unit_name ?? 'No unit'} · ${viewedLease.starts_at ?? '—'} → ${viewedLease.ends_at ?? '—'}`}
                    actions={
                        <>
                            {(viewedLease.has_agreement_text ||
                                viewedLease.has_agreement_document) && (
                                <Button type="button" size="sm" asChild>
                                    <a
                                        href={
                                            agreementPrintRoute({
                                                property: propertySlug,
                                                occupant:
                                                    viewedLease.occupant_id,
                                            }).url
                                        }
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <Printer className="size-4" />
                                        Agreement
                                    </a>
                                </Button>
                            )}
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                asChild
                            >
                                <a
                                    href={
                                        leaseSchedulePdf({
                                            property: propertySlug,
                                            lease: viewedLease.id,
                                        }).url
                                    }
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Payment schedule
                                </a>
                            </Button>
                            {canRemind && viewedLease.is_overdue && (
                                <Button
                                    type="button"
                                    size="sm"
                                    className="bg-brand-accent text-on-accent hover:bg-brand-accent/90"
                                    onClick={() =>
                                        sendReminderFromView(viewedLease)
                                    }
                                >
                                    <Send className="size-4" />
                                    Remind
                                </Button>
                            )}
                            {canAmendRent && viewedLease.is_active && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={openAmendRent}
                                >
                                    <SquarePen className="size-4" />
                                    Amend rent
                                </Button>
                            )}
                            {viewedLease.expiring_soon && aiEnabled && (
                                <Button
                                    type="button"
                                    size="sm"
                                    className="bg-action-view-fill text-white hover:bg-action-view-fill hover:brightness-95"
                                    onClick={() => suggestFromView(viewedLease)}
                                >
                                    <Sparkles className="size-4" />
                                    Suggest rent
                                </Button>
                            )}
                            {canEndLease && viewedLease.is_active && (
                                <Button
                                    type="button"
                                    size="sm"
                                    className="bg-action-danger-fill text-white hover:bg-action-danger-fill hover:brightness-95"
                                    onClick={() =>
                                        endLeaseFromView(viewedLease)
                                    }
                                >
                                    <Power className="size-4" />
                                    End lease
                                </Button>
                            )}
                        </>
                    }
                    footer={<OverlayFooter onCancel={closeView} />}
                >
                    <div className="flex flex-wrap gap-1 py-2">
                        {statusBadges(viewedLease)}
                    </div>

                    <dl className="grid gap-x-6 gap-y-3 py-2 text-sm">
                        {(
                            [
                                ['Occupant', viewedLease.occupant_name || '—'],
                                ['Unit', viewedLease.unit_name ?? '—'],
                                [
                                    'Rent amount',
                                    `${formatMoney(viewedLease.rent_amount, viewedLease.currency)}`,
                                ],
                                [
                                    'Outstanding',
                                    viewedLease.outstanding !== '0.00'
                                        ? formatMoney(
                                              viewedLease.outstanding,
                                              viewedLease.currency,
                                          )
                                        : 'Paid up',
                                ],
                                ['Starts', viewedLease.starts_at ?? '—'],
                                ['Ends', viewedLease.ends_at ?? '—'],
                                [
                                    'Last reminded',
                                    viewedLease.last_reminded_ago ?? 'Never',
                                ],
                            ] as [string, string][]
                        ).map(([label, value]) => (
                            <div
                                key={label}
                                className="grid grid-cols-[8rem_1fr] gap-2"
                            >
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="min-w-0 break-words">{value}</dd>
                            </div>
                        ))}

                        <div className="grid grid-cols-[8rem_1fr] gap-2">
                            <dt className="text-muted-foreground">Agreement</dt>
                            <dd className="min-w-0 break-words">
                                {viewedLease.has_agreement_text ||
                                viewedLease.has_agreement_document ? (
                                    <span className="flex flex-col gap-1">
                                        <a
                                            href={
                                                agreementPrintRoute({
                                                    property: propertySlug,
                                                    occupant:
                                                        viewedLease.occupant_id,
                                                }).url
                                            }
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="underline underline-offset-4"
                                        >
                                            View printable agreement
                                        </a>
                                        {viewedLease.expiring_soon && (
                                            <a
                                                href={`${draftingPage().url}?${new URLSearchParams(
                                                    {
                                                        type: 'lease_expiry_notice',
                                                        tenant_name:
                                                            viewedLease.occupant_name ??
                                                            '',
                                                        expiry_date:
                                                            viewedLease.ends_at ??
                                                            '',
                                                    },
                                                )}`}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="underline underline-offset-4"
                                            >
                                                Draft renewal letter
                                            </a>
                                        )}
                                    </span>
                                ) : (
                                    'None uploaded'
                                )}
                            </dd>
                        </div>
                    </dl>

                    {viewedLease.move_out_notice && (
                        <div className="mt-2 rounded-lg border border-border-strong p-3">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="font-medium">Move-out notice</h2>
                                <Badge variant="warning">
                                    Moving out{' '}
                                    {viewedLease.move_out_notice.move_out_date}
                                </Badge>
                            </div>
                            {viewedLease.move_out_notice.note && (
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {viewedLease.move_out_notice.note}
                                </p>
                            )}
                            {canAcknowledgeMoveOut && (
                                <Form
                                    {...acknowledgeMoveOut.form(
                                        viewedLease.move_out_notice.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                    className="mt-2"
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            <Check className="size-4" />
                                            Acknowledge
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </div>
                    )}

                    {viewedLease.refund_state === 'missing' && (
                        <div className="mt-2 rounded-lg border border-border-strong p-3">
                            <p className="text-sm">
                                This lease ended holding{' '}
                                <span className="font-medium tabular-nums">
                                    {formatMoney(
                                        viewedLease.deposit,
                                        viewedLease.currency,
                                    )}
                                </span>{' '}
                                in deposit with no refund requested.
                            </p>
                            <Link
                                href={depositRefundsIndex().url}
                                className="mt-2 inline-flex items-center gap-1 text-sm text-muted-foreground underline underline-offset-4"
                            >
                                Request a refund
                            </Link>
                        </div>
                    )}

                    {viewedLease.utility_breakdown && (
                        <div className="mt-2">
                            <h2 className="font-medium">Total payable</h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Rent, utilities and additional charges for this
                                unit.
                            </p>
                            {viewedLease.utility_breakdown.lines.length === 0 &&
                            viewedLease.utility_breakdown.extra_lines.length ===
                                0 &&
                            viewedLease.rent_amount === null ? (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    No rent, utility or additional charges
                                    recorded yet.
                                </p>
                            ) : (
                                <dl className="mt-3 grid gap-x-6 gap-y-3 text-sm">
                                    <div className="grid grid-cols-[8rem_1fr_auto] items-baseline gap-2">
                                        <dt className="text-muted-foreground">
                                            Rent
                                        </dt>
                                        <dd className="min-w-0 text-xs text-muted-foreground">
                                            {(
                                                {
                                                    daily: 'per day',
                                                    weekly: 'per week',
                                                    monthly: 'per month',
                                                    yearly: 'per year',
                                                } as Record<string, string>
                                            )[
                                                viewedLease.rent_frequency ?? ''
                                            ] ?? ''}
                                        </dd>
                                        <dd className="text-right font-medium tabular-nums">
                                            {formatMoney(
                                                viewedLease.rent_amount,
                                                viewedLease.currency,
                                            )}
                                        </dd>
                                    </div>
                                    {viewedLease.increment_preview && (
                                        <div className="grid grid-cols-[8rem_1fr_auto] items-baseline gap-2">
                                            <dt className="text-muted-foreground">
                                                Scheduled increase
                                            </dt>
                                            <dd className="min-w-0 text-xs text-muted-foreground">
                                                {
                                                    viewedLease
                                                        .increment_preview
                                                        .annual_percent
                                                }
                                                % yearly from{' '}
                                                {
                                                    viewedLease
                                                        .increment_preview
                                                        .effective_date
                                                }
                                            </dd>
                                            <dd className="text-right font-medium tabular-nums">
                                                {formatMoney(
                                                    viewedLease
                                                        .increment_preview
                                                        .amount,
                                                    viewedLease.currency,
                                                )}
                                            </dd>
                                        </div>
                                    )}
                                    {viewedLease.utility_breakdown.lines.map(
                                        (line) => (
                                            <div
                                                key={line.charge_id}
                                                className="grid grid-cols-[8rem_1fr_auto] items-baseline gap-2"
                                            >
                                                <dt className="text-muted-foreground">
                                                    {line.name}
                                                </dt>
                                                <dd className="min-w-0 text-xs break-words">
                                                    {line.detail}
                                                    {line.last_reading && (
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            · last{' '}
                                                            {line.last_reading}
                                                            {line.last_read_on
                                                                ? ` on ${line.last_read_on}`
                                                                : ''}
                                                        </span>
                                                    )}
                                                    {line.absorbed !==
                                                        '0.00' && (
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            ·{' '}
                                                            {formatMoney(
                                                                line.absorbed,
                                                                viewedLease.currency,
                                                            )}{' '}
                                                            absorbed by landlord
                                                        </span>
                                                    )}
                                                </dd>
                                                <dd className="text-right font-medium tabular-nums">
                                                    {formatMoney(
                                                        line.amount,
                                                        viewedLease.currency,
                                                    )}
                                                </dd>
                                            </div>
                                        ),
                                    )}
                                    {viewedLease.utility_breakdown.extras !==
                                        '0.00' && (
                                        <div className="grid grid-cols-[8rem_1fr_auto] items-baseline gap-2">
                                            <dt className="text-muted-foreground">
                                                Additional charges
                                            </dt>
                                            <dd className="min-w-0 text-xs text-muted-foreground">
                                                {
                                                    viewedLease
                                                        .utility_breakdown
                                                        .extra_lines.length
                                                }{' '}
                                                charge
                                                {viewedLease.utility_breakdown
                                                    .extra_lines.length === 1
                                                    ? ''
                                                    : 's'}{' '}
                                                on this lease
                                            </dd>
                                            <dd className="text-right font-medium tabular-nums">
                                                {formatMoney(
                                                    viewedLease
                                                        .utility_breakdown
                                                        .extras,
                                                    viewedLease.currency,
                                                )}
                                            </dd>
                                        </div>
                                    )}
                                    <div className="grid grid-cols-[8rem_1fr_auto] items-baseline gap-2 border-t border-border-strong pt-2">
                                        <dt className="text-muted-foreground">
                                            Total
                                        </dt>
                                        <dd />
                                        <dd className="text-right font-semibold tabular-nums">
                                            {formatMoney(
                                                viewedLease.utility_breakdown
                                                    .total,
                                                viewedLease.currency,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                            )}
                        </div>
                    )}

                    {viewedLease.rent_history.length > 1 && (
                        <div className="mt-2">
                            <h2 className="font-medium">Rent history</h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Earlier periods keep the rate that was in effect
                                — only future dues move.
                            </p>
                            <dl className="mt-3 grid gap-x-6 gap-y-3 text-sm">
                                {viewedLease.rent_history.map((row) => (
                                    <div
                                        key={row.id}
                                        className="grid grid-cols-[8rem_1fr_auto] items-baseline gap-2"
                                    >
                                        <dt className="text-muted-foreground">
                                            From {row.effective_date}
                                        </dt>
                                        <dd />
                                        <dd className="text-right font-medium tabular-nums">
                                            {formatMoney(
                                                row.amount,
                                                viewedLease.currency,
                                            )}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    )}

                    {viewedLease.utility_breakdown && (
                        <div className="mt-2">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="font-medium">
                                    Additional charges
                                </h2>
                                {canManageExtras && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={openExtraCreate}
                                    >
                                        <Plus className="size-4" />
                                        Add charge
                                    </Button>
                                )}
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Parking, pets and other fees on this lease —
                                billed with the total above.
                            </p>
                            {viewedLease.additional_charges.length === 0 ? (
                                <p className="mt-3 text-sm text-muted-foreground">
                                    No additional charges on this lease yet.
                                </p>
                            ) : (
                                <ul className="mt-3 grid gap-2 text-sm">
                                    {viewedLease.additional_charges.map(
                                        (extra) => (
                                            <li
                                                key={extra.id}
                                                className="flex items-center justify-between gap-2"
                                            >
                                                <div className="min-w-0">
                                                    <span className="font-medium">
                                                        {extra.name}
                                                    </span>{' '}
                                                    <span className="text-xs text-muted-foreground">
                                                        {extra.kind_label} ·{' '}
                                                        {formatMoney(
                                                            extra.amount,
                                                            extra.currency,
                                                        )}
                                                        {!extra.is_active && (
                                                            <> · inactive</>
                                                        )}
                                                    </span>
                                                </div>
                                                {canManageExtras && (
                                                    <div className="flex shrink-0 gap-1">
                                                        <ActionIconButton
                                                            icon={<SquarePen />}
                                                            label={`Edit ${extra.name}`}
                                                            color="edit"
                                                            onClick={() =>
                                                                openExtraEdit(
                                                                    extra,
                                                                )
                                                            }
                                                        />
                                                        <ActionIconButton
                                                            icon={<Trash2 />}
                                                            label={`Delete ${extra.name}`}
                                                            color="danger"
                                                            onClick={() =>
                                                                setDeleteExtra(
                                                                    extra,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                )}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            )}
                        </div>
                    )}
                </ResponsiveOverlay>
            )}

            {viewedLease && (
                <ResponsiveOverlay
                    open={isExtraCreateOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeExtraSheets();
                        }
                    }}
                    title="Add an additional charge"
                    description={`Fixed or one-time fees on ${viewedLease.occupant_name}'s lease.`}
                    footer={
                        <OverlayFooter
                            onCancel={closeExtraSheets}
                            actions={[
                                {
                                    label: 'Add charge',
                                    form: 'lease-extra-form',
                                    type: 'submit',
                                },
                            ]}
                        />
                    }
                >
                    <Form
                        key="extra-new"
                        id="lease-extra-form"
                        {...storeExtra.form({
                            property: propertySlug,
                            lease: viewedLease.id,
                        })}
                        options={{ preserveScroll: true }}
                        onSuccess={() => closeExtraSheets()}
                        className="grid gap-4 py-2"
                    >
                        {({ errors }) =>
                            extraFields(errors, 'extra-new', 'create')
                        }
                    </Form>
                </ResponsiveOverlay>
            )}

            {viewedLease && editExtra && (
                <ResponsiveOverlay
                    open={isExtraEditOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeExtraSheets();
                        }
                    }}
                    title={`Edit ${editExtra.name}`}
                    description="Reprice, re-ledger, or pause billing."
                    footer={
                        <OverlayFooter
                            onCancel={closeExtraSheets}
                            actions={[
                                {
                                    label: 'Save changes',
                                    form: 'lease-extra-edit-form',
                                    type: 'submit',
                                },
                            ]}
                        />
                    }
                >
                    <Form
                        key={editExtra.id}
                        id="lease-extra-edit-form"
                        {...updateExtra.form({
                            property: propertySlug,
                            lease: viewedLease.id,
                            extra: editExtra.id,
                        })}
                        options={{ preserveScroll: true }}
                        onSuccess={() => closeExtraSheets()}
                        className="grid gap-4 py-2"
                    >
                        {({ errors }) =>
                            extraFields(errors, 'extra-edit', 'edit')
                        }
                    </Form>
                </ResponsiveOverlay>
            )}

            {viewedLease && deleteExtra !== null && (
                <ConfirmDeleteOverlay
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setDeleteExtra(null);
                        }
                    }}
                    action={
                        destroyExtra({
                            property: propertySlug,
                            lease: viewedLease.id,
                            extra: deleteExtra.id,
                        }).url
                    }
                    title={`Delete ${deleteExtra.name}?`}
                    description="This removes the charge from the lease. Future totals stop listing it."
                    onSuccess={() => setDeleteExtra(null)}
                />
            )}

            <ResponsiveOverlay
                open={isBulkExtraOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        closeBulkExtraSheet();
                    }
                }}
                title={`Add a charge to ${selected.length} ${selected.length === 1 ? 'lease' : 'leases'}`}
                description="One fee posted to every selected lease. Ended leases are skipped."
                footer={
                    <OverlayFooter
                        onCancel={closeBulkExtraSheet}
                        actions={[
                            {
                                label: 'Add charge',
                                form: 'lease-bulk-extra-form',
                                type: 'submit',
                            },
                        ]}
                    />
                }
            >
                <Form
                    key="extra-bulk-new"
                    id="lease-bulk-extra-form"
                    {...bulkStoreExtra.form({
                        property: propertySlug,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => {
                        closeBulkExtraSheet();
                        setSelected([]);
                    }}
                    className="grid gap-4 py-2"
                >
                    {({ errors }) => (
                        <>
                            {selected.map((id) => (
                                <input
                                    key={id}
                                    type="hidden"
                                    name="lease_ids[]"
                                    value={String(id)}
                                />
                            ))}
                            <div className="grid gap-2">
                                <Label htmlFor="bulk-extra-name">
                                    Charge name
                                </Label>
                                <Input
                                    id="bulk-extra-name"
                                    name="name"
                                    placeholder="Fence levy"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <fieldset className="space-y-3">
                                <legend className="text-sm font-medium">
                                    Billing type
                                </legend>
                                <input
                                    type="hidden"
                                    name="kind"
                                    value={bulkExtraKind}
                                />
                                <RadioGroup
                                    value={bulkExtraKind}
                                    onValueChange={(value) =>
                                        setBulkExtraKind(
                                            value as 'fixed' | 'one_time',
                                        )
                                    }
                                    className="space-y-3"
                                >
                                    {(
                                        [
                                            [
                                                'fixed',
                                                'Every period',
                                                'A flat amount every period.',
                                            ],
                                            [
                                                'one_time',
                                                'One-time',
                                                'Billed once against the next invoice, then done.',
                                            ],
                                        ] as [string, string, string][]
                                    ).map(([value, label, hint]) => (
                                        <div
                                            key={value}
                                            className="flex items-start gap-2"
                                        >
                                            <RadioGroupItem
                                                id={`bulk-extra-kind-${value}`}
                                                value={value}
                                                className="mt-0.5"
                                            />
                                            <div className="grid gap-0.5">
                                                <Label
                                                    htmlFor={`bulk-extra-kind-${value}`}
                                                    className="cursor-pointer"
                                                >
                                                    {label}
                                                </Label>
                                                <p className="text-xs text-muted-foreground">
                                                    {hint}
                                                </p>
                                            </div>
                                        </div>
                                    ))}
                                </RadioGroup>
                                <InputError message={errors.kind} />
                            </fieldset>

                            <div className="grid grid-cols-2 gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="bulk-extra-amount">
                                        Amount ({bulkExtraCurrency})
                                    </Label>
                                    <Input
                                        id="bulk-extra-amount"
                                        name="amount"
                                        type="number"
                                        inputMode="decimal"
                                        step="0.01"
                                        min="0"
                                        placeholder="2000.00"
                                    />
                                    <InputError message={errors.amount} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="bulk-extra-currency">
                                        Currency
                                    </Label>
                                    <input
                                        type="hidden"
                                        name="currency"
                                        value={bulkExtraCurrency}
                                    />
                                    <Select
                                        value={bulkExtraCurrency}
                                        onValueChange={setBulkExtraCurrency}
                                    >
                                        <SelectTrigger
                                            id="bulk-extra-currency"
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Select currency" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {['KES', 'USD', 'EUR', 'GBP'].map(
                                                (value) => (
                                                    <SelectItem
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {value}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.currency} />
                                </div>
                            </div>

                            <Collapsible className="group/collapsible">
                                <CollapsibleTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="justify-start gap-1 px-0 text-muted-foreground"
                                    >
                                        <ChevronRight className="size-4 transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                                        Accounting (optional)
                                    </Button>
                                </CollapsibleTrigger>
                                <CollapsibleContent className="grid gap-2 pt-2">
                                    <Label htmlFor="bulk-extra-gl-code">
                                        Accounting code
                                    </Label>
                                    <Input
                                        id="bulk-extra-gl-code"
                                        name="gl_code"
                                        placeholder="4100-levy"
                                        maxLength={32}
                                    />
                                    <InputError message={errors.gl_code} />
                                </CollapsibleContent>
                            </Collapsible>
                        </>
                    )}
                </Form>
            </ResponsiveOverlay>

            <ResponsiveOverlay
                open={isUtilityBillOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        closeUtilityBillSheet();
                    }
                }}
                title="Add utility bill to rent"
                description={
                    occupied_leases_count > 0
                        ? `Split equally across ${occupied_leases_count} occupied ${occupied_leases_count === 1 ? 'lease' : 'leases'}. Vacant units bill nobody.`
                        : 'No occupied leases to bill yet.'
                }
                footer={
                    <OverlayFooter
                        onCancel={closeUtilityBillSheet}
                        actions={[
                            {
                                label: 'Post bill',
                                form: 'lease-utility-bill-form',
                                type: 'submit',
                            },
                        ]}
                    />
                }
            >
                <Form
                    key="utility-bill-new"
                    id="lease-utility-bill-form"
                    {...storeUtilityBill.form({
                        property: propertySlug,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={closeUtilityBillSheet}
                    className="grid gap-4 py-2"
                >
                    {({ errors }) => (
                        <>
                            <input type="hidden" name="mode" value="equal" />
                            <div className="grid gap-2">
                                <Label htmlFor="utility-bill-name">
                                    Bill name
                                </Label>
                                <Input
                                    id="utility-bill-name"
                                    name="name"
                                    placeholder="Water — November"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid grid-cols-2 gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="utility-bill-total">
                                        Total ({utilityBillCurrency})
                                    </Label>
                                    <Input
                                        id="utility-bill-total"
                                        name="total"
                                        type="number"
                                        inputMode="decimal"
                                        step="0.01"
                                        min="0"
                                        placeholder="6000.00"
                                    />
                                    <InputError message={errors.total} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="utility-bill-currency">
                                        Currency
                                    </Label>
                                    <input
                                        type="hidden"
                                        name="currency"
                                        value={utilityBillCurrency}
                                    />
                                    <Select
                                        value={utilityBillCurrency}
                                        onValueChange={setUtilityBillCurrency}
                                    >
                                        <SelectTrigger
                                            id="utility-bill-currency"
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Select currency" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {['KES', 'USD', 'EUR', 'GBP'].map(
                                                (value) => (
                                                    <SelectItem
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {value}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.currency} />
                                </div>
                            </div>

                            <Collapsible className="group/collapsible">
                                <CollapsibleTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="justify-start gap-1 px-0 text-muted-foreground"
                                    >
                                        <ChevronRight className="size-4 transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                                        Accounting (optional)
                                    </Button>
                                </CollapsibleTrigger>
                                <CollapsibleContent className="grid gap-2 pt-2">
                                    <Label htmlFor="utility-bill-gl-code">
                                        Accounting code
                                    </Label>
                                    <Input
                                        id="utility-bill-gl-code"
                                        name="gl_code"
                                        placeholder="4100-water"
                                        maxLength={32}
                                    />
                                    <InputError message={errors.gl_code} />
                                </CollapsibleContent>
                            </Collapsible>
                        </>
                    )}
                </Form>
            </ResponsiveOverlay>

            {viewedLease && (
                <ResponsiveOverlay
                    open={isAmendOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeAmendSheet();
                        }
                    }}
                    title="Amend rent"
                    description={`Change what ${viewedLease.occupant_name}'s lease charges from the date below. Earlier periods keep their rate.`}
                    footer={
                        <OverlayFooter
                            onCancel={closeAmendSheet}
                            actions={[
                                {
                                    label: 'Amend rent',
                                    form: 'lease-amend-form',
                                    type: 'submit',
                                },
                            ]}
                        />
                    }
                >
                    <Form
                        key={`amend-${viewedLease.id}-${viewedLease.rent_history.length}`}
                        id="lease-amend-form"
                        {...amendLeaseRent.form({
                            property: propertySlug,
                            lease: viewedLease.id,
                        })}
                        options={{ preserveScroll: true }}
                        onSuccess={() => closeAmendSheet()}
                        className="grid gap-4 py-2"
                    >
                        {({ errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="amend-effective-date">
                                        Takes effect
                                    </Label>
                                    <Input
                                        id="amend-effective-date"
                                        name="effective_date"
                                        type="date"
                                        min={viewedLease.starts_at ?? undefined}
                                        defaultValue={new Date()
                                            .toISOString()
                                            .slice(0, 10)}
                                    />
                                    <InputError
                                        message={errors.effective_date}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="amend-rent-amount">
                                        New rent (
                                        {viewedLease.currency ?? 'KES'})
                                    </Label>
                                    <Input
                                        id="amend-rent-amount"
                                        name="rent_amount"
                                        type="number"
                                        inputMode="decimal"
                                        step="0.01"
                                        min="0"
                                        placeholder="20000.00"
                                        defaultValue={
                                            viewedLease.rent_amount ?? ''
                                        }
                                    />
                                    <InputError message={errors.rent_amount} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="amend-increment-percent">
                                        Yearly increase % (optional)
                                    </Label>
                                    <Input
                                        id="amend-increment-percent"
                                        name="increment_percent"
                                        type="number"
                                        inputMode="decimal"
                                        step="0.1"
                                        min="0"
                                        max="100"
                                        placeholder="5"
                                        defaultValue={
                                            viewedLease.rent_increment_schedule
                                                ?.annual_percent ?? ''
                                        }
                                    />
                                    <InputError
                                        message={errors.increment_percent}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="amend-increment-date">
                                        Increase takes effect
                                    </Label>
                                    <Input
                                        id="amend-increment-date"
                                        name="increment_effective_date"
                                        type="date"
                                        min={viewedLease.starts_at ?? undefined}
                                        defaultValue={
                                            viewedLease.rent_increment_schedule
                                                ?.effective_date ?? ''
                                        }
                                    />
                                    <InputError
                                        message={
                                            errors.increment_effective_date
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Empty the percent to remove the
                                        scheduled increase.
                                    </p>
                                </div>
                            </>
                        )}
                    </Form>
                </ResponsiveOverlay>
            )}

            <Dialog
                open={endTarget !== null}
                onOpenChange={(open) => !open && closeLeaseDialog()}
            >
                <DialogContent>
                    <DialogTitle>
                        End lease for {endTarget?.occupant_name}?
                    </DialogTitle>
                    <DialogDescription>
                        This ends the lease on unit {endTarget?.unit_name} today
                        and keeps rental history. Please enter your password to
                        confirm.
                    </DialogDescription>
                    <form onSubmit={submitEndLease} className="space-y-6">
                        <div className="grid gap-2">
                            <Label
                                htmlFor="end_lease_password"
                                className="sr-only"
                            >
                                Password
                            </Label>
                            <PasswordInput
                                id="end_lease_password"
                                name="password"
                                ref={passwordInput}
                                placeholder="Password"
                                autoComplete="current-password"
                            />
                            <InputError message={passwordError} />
                        </div>
                        <DialogFooter>
                            <OverlayFooter
                                cancelClosesDialog
                                actions={[
                                    {
                                        label: 'End lease',
                                        tone: 'danger',
                                        type: 'submit',
                                    },
                                ]}
                            />
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={suggestTarget !== null}
                onOpenChange={(open) => !open && closeLeaseDialog()}
            >
                <DialogContent>
                    <DialogTitle>
                        Renewal suggestion — {suggestTarget?.occupant_name}
                    </DialogTitle>
                    <DialogDescription>
                        Unit {suggestTarget?.unit_name}, ends{' '}
                        {suggestTarget?.ends_at}. Current rent:{' '}
                        {formatMoney(
                            suggestTarget?.rent_amount ?? null,
                            suggestTarget?.currency,
                        )}
                        .
                        {suggestTarget?.increment_preview && (
                            <>
                                {' '}
                                Scheduled increment: rent becomes{' '}
                                {formatMoney(
                                    suggestTarget.increment_preview.amount,
                                    suggestTarget?.currency,
                                )}{' '}
                                from{' '}
                                {suggestTarget.increment_preview.effective_date}
                                .
                            </>
                        )}
                    </DialogDescription>

                    {suggestBusy ? (
                        <p className="text-sm text-muted-foreground">
                            Thinking…
                        </p>
                    ) : suggestion ? (
                        <div className="space-y-3">
                            <p className="text-2xl font-semibold tabular-nums">
                                {formatMoney(
                                    suggestion.suggested_rent,
                                    suggestTarget?.currency,
                                )}
                                <span className="ml-1 text-sm font-normal text-muted-foreground">
                                    / month
                                </span>
                            </p>
                            {suggestion.reasoning && (
                                <p className="text-sm text-muted-foreground">
                                    {suggestion.reasoning}
                                </p>
                            )}
                            <Button asChild size="sm" variant="outline">
                                <a
                                    href={`${draftingPage().url}?${new URLSearchParams(
                                        {
                                            type: 'lease_expiry_notice',
                                            tenant_name:
                                                suggestTarget?.occupant_name ??
                                                '',
                                            expiry_date:
                                                suggestTarget?.ends_at ?? '',
                                            suggested_rent: String(
                                                suggestion.suggested_rent,
                                            ),
                                        },
                                    )}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Draft renewal letter with this rent
                                </a>
                            </Button>
                        </div>
                    ) : (
                        <Button onClick={fetchSuggestion}>
                            <Sparkles className="size-4" />
                            Generate suggestion
                        </Button>
                    )}

                    <DialogFooter>
                        <OverlayFooter cancelClosesDialog cancelLabel="Close" />
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

LeasesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Properties',
            href: propertiesIndex().url,
        },
        {
            title: 'Leases',
        },
    ],
};
