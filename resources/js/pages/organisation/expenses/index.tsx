import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    Check,
    SquarePen,
    Plus,
    Receipt,
    SearchX,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { ActionIconButton } from '@/components/action-icon-button';
import { BulkDeleteBar } from '@/components/bulk-delete-bar';
import ConfirmDeleteOverlay from '@/components/confirm-delete-overlay';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { LabelledIconButton } from '@/components/labelled-icon-button';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Empty } from '@/components/ui/empty';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Pagination } from '@/components/ui/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useOverlayParam } from '@/hooks/use-overlay-param';
import { formatDate } from '@/lib/format-date';
import { formatMoney } from '@/lib/format-money';
import {
    approve as approveExpense,
    create,
    destroy as destroyExpense,
    edit,
    index as expensesIndexRoute,
    pay as payExpense,
} from '@/routes/tenant/expenses';
import { update as updateBudgets } from '@/routes/tenant/expenses/budgets';
import {
    destroy as destroyRecurring,
    store as storeRecurring,
    update as updateRecurring,
} from '@/routes/tenant/expenses/recurring';
import { update as updateExpenseSettings } from '@/routes/tenant/expenses/settings';
import { bulk as trashBulk } from '@/routes/tenant/trash';

type ExpenseRow = {
    id: number;
    asset_name: string | null;
    asset_type: string | null;
    unit_name: string | null;
    category: string;
    amount: string | null;
    currency: string | null;
    spent_on: string | null;
    notes: string | null;
    status: string;
    has_receipt: boolean;
    receipt_url: string | null;
    deletable: boolean;
};

type RecurringTemplate = {
    id: number;
    name: string;
    category: string;
    amount: string | null;
    currency: string | null;
    day_of_month: number;
    is_active: boolean;
    last_generated_on: string | null;
    asset_name: string | null;
    expenseable_type: 'property' | 'land_parcel';
    expenseable_id: number | null;
    unit_id: number | null;
    notes: string | null;
};

type TargetOption = {
    id: number;
    name: string;
    units?: { id: number; name: string }[];
};

type BudgetRow = {
    property_id: number;
    property_name: string;
    budget: string | null;
    spent_mtd: string;
    over: boolean;
};

type Props = {
    expenses: {
        data: ExpenseRow[];
        current_page: number;
        last_page: number;
    };
    filters: { category: string; status: string };
    categories: string[];
    statuses: string[];
    approval_threshold: string | null;
    recurring: RecurringTemplate[];
    budgets: BudgetRow[];
    targets: {
        properties: TargetOption[];
        land_parcels: TargetOption[];
    };
};

export default function ExpensesIndex({
    expenses,
    filters,
    categories,
    statuses,
    approval_threshold,
    recurring,
    budgets,
    targets,
}: Props) {
    const [category, setCategory] = useState(filters.category || 'all');
    const [status, setStatus] = useState(filters.status || 'all');
    const [threshold, setThreshold] = useState(approval_threshold ?? '');
    const { query, setOverlayParam } = useOverlayParam();
    const [deleteRecurringTarget, setDeleteRecurringTarget] =
        useState<RecurringTemplate | null>(null);

    const { context } = usePage().props;
    const canDelete = (context?.permissions ?? []).includes('expense.manage');
    const canApprove =
        canDelete || (context?.permissions ?? []).includes('expense.approve');

    const [deleteTarget, setDeleteTarget] = useState<ExpenseRow | null>(null);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const pageIds = expenses.data.map((expense) => expense.id);
    const allSelected =
        pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));

    // The delete overlay is local state, so it closes itself once the
    // fresh props come back without the row. A failed confirm (wrong
    // password) keeps the row — and the overlay — put.
    useEffect(() => {
        if (
            deleteTarget !== null &&
            !expenses.data.some((expense) => expense.id === deleteTarget.id)
        ) {
            setDeleteTarget(null);
        }
    }, [expenses.data, deleteTarget]);

    // Selection never outlives the page: a refetch that drops a row also
    // drops its tick, so the bulk payload can only name visible rows.
    useEffect(() => {
        setSelectedIds((current) =>
            current.filter((id) =>
                expenses.data.some((expense) => expense.id === id),
            ),
        );
    }, [expenses.data]);

    const applyFilter = (value: string) => {
        setCategory(value);
        router.get(
            expensesIndexRoute.url({
                query: {
                    category: value === 'all' ? '' : value,
                    status: status === 'all' ? '' : status,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const applyStatusFilter = (value: string) => {
        setStatus(value);
        router.get(
            expensesIndexRoute.url({
                query: {
                    category: category === 'all' ? '' : category,
                    status: value === 'all' ? '' : value,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const saveThreshold = () => {
        router.put(
            updateExpenseSettings.url(),
            {
                approval_threshold: threshold === '' ? null : threshold,
            },
            { preserveState: true },
        );
    };

    return (
        <>
            <Head title="Expenses" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading
                        className="min-w-0 flex-1"
                        level="h1"
                        title="Expenses"
                        description="Maintenance, renovation and other costs across your assets."
                    />
                    <div className="flex items-center gap-2">
                        <Select
                            value={category || 'all'}
                            onValueChange={applyFilter}
                        >
                            <SelectTrigger className="w-44">
                                <SelectValue placeholder="All categories" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All categories
                                </SelectItem>
                                {categories.map((c) => (
                                    <SelectItem
                                        key={c}
                                        value={c}
                                        className="capitalize"
                                    >
                                        {c}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select
                            value={status || 'all'}
                            onValueChange={applyStatusFilter}
                        >
                            <SelectTrigger className="w-36">
                                <SelectValue placeholder="All statuses" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All statuses
                                </SelectItem>
                                {statuses.map((s) => (
                                    <SelectItem
                                        key={s}
                                        value={s}
                                        className="capitalize"
                                    >
                                        {s}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <LabelledIconButton
                            icon={<Plus />}
                            label="Record expense"
                            tooltip="Record an expense against a property"
                            color="primary"
                            href={create().url}
                            data-test="new-expense-button"
                            className="ml-auto max-w-20 sm:max-w-24"
                        />
                    </div>
                </div>

                <BulkDeleteBar
                    pageIds={pageIds}
                    selectedIds={selectedIds}
                    onSelectionChange={setSelectedIds}
                    onDelete={() => setBulkOpen(true)}
                    onClear={() => setSelectedIds([])}
                    canDelete={canDelete}
                    noun="expenses"
                />

                {canDelete && (
                    <Card className="gap-3 p-4 sm:py-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <p className="min-w-0 flex-1 text-sm">
                                <span className="font-medium">
                                    Approval threshold
                                </span>{' '}
                                <span className="text-muted-foreground">
                                    {approval_threshold
                                        ? `Receipts above ${formatMoney(approval_threshold, 'KES')} wait for approval.`
                                        : 'Everything releases on log.'}
                                </span>
                            </p>
                            <div className="flex items-center gap-2">
                                <Input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={threshold}
                                    onChange={(event) =>
                                        setThreshold(event.target.value)
                                    }
                                    placeholder="No limit"
                                    aria-label="Approval threshold"
                                    className="w-32"
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={saveThreshold}
                                >
                                    Save
                                </Button>
                            </div>
                        </div>
                    </Card>
                )}

                {canDelete && (
                    <RecurringCard
                        recurring={recurring}
                        targets={targets}
                        categories={categories}
                        query={query}
                        setOverlayParam={setOverlayParam}
                        deleteTarget={deleteRecurringTarget}
                        setDeleteTarget={setDeleteRecurringTarget}
                    />
                )}

                {canDelete && budgets.length > 0 && (
                    <BudgetsCard budgets={budgets} />
                )}

                {expenses.data.length === 0 ? (
                    <Empty
                        icon={<Receipt className="size-4" />}
                        title="No expenses recorded yet"
                        description="Maintenance, renovation and other costs will appear here."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border border-input">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-xs tracking-wide text-muted-foreground uppercase">
                                    {canDelete && (
                                        <th className="w-8 px-3 py-2">
                                            <Checkbox
                                                checked={
                                                    allSelected
                                                        ? true
                                                        : selectedIds.length ===
                                                            0
                                                          ? false
                                                          : 'indeterminate'
                                                }
                                                onCheckedChange={() =>
                                                    setSelectedIds(
                                                        allSelected
                                                            ? []
                                                            : [...pageIds],
                                                    )
                                                }
                                                aria-label="Select all expenses on this page"
                                            />
                                        </th>
                                    )}
                                    <th className="px-3 py-2">Asset</th>
                                    <th className="px-3 py-2">Unit</th>
                                    <th className="px-3 py-2">Category</th>
                                    <th className="px-3 py-2">Status</th>
                                    <th className="px-3 py-2">Amount</th>
                                    <th className="px-3 py-2">Date</th>
                                    <th className="px-3 py-2 text-right">
                                        Receipt
                                    </th>
                                    <th className="px-3 py-2 text-right">
                                        Edit
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {expenses.data.map((expense) => (
                                    <tr
                                        key={expense.id}
                                        className={
                                            selectedIds.includes(expense.id)
                                                ? 'border-b bg-muted/60 last:border-0'
                                                : 'border-b last:border-0'
                                        }
                                    >
                                        {canDelete && (
                                            <td className="px-3 py-2">
                                                <Checkbox
                                                    checked={selectedIds.includes(
                                                        expense.id,
                                                    )}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        setSelectedIds(
                                                            (current) =>
                                                                checked === true
                                                                    ? [
                                                                          ...current,
                                                                          expense.id,
                                                                      ]
                                                                    : current.filter(
                                                                          (
                                                                              id,
                                                                          ) =>
                                                                              id !==
                                                                              expense.id,
                                                                      ),
                                                        )
                                                    }
                                                    aria-label={`Select expense ${expense.asset_name ?? `expense ${expense.id}`}`}
                                                />
                                            </td>
                                        )}
                                        <td className="px-3 py-2 font-medium">
                                            {expense.asset_name}
                                        </td>
                                        <td className="px-3 py-2 text-muted-foreground">
                                            {expense.unit_name ?? '—'}
                                        </td>
                                        <td className="px-3 py-2">
                                            <Badge
                                                variant="secondary"
                                                className="capitalize"
                                            >
                                                {expense.category}
                                            </Badge>
                                        </td>
                                        <td className="px-3 py-2">
                                            <Badge
                                                variant={
                                                    expense.status === 'pending'
                                                        ? 'warning'
                                                        : expense.status ===
                                                            'approved'
                                                          ? 'success'
                                                          : 'neutral'
                                                }
                                                className="capitalize"
                                            >
                                                {expense.status}
                                            </Badge>
                                        </td>
                                        <td className="px-3 py-2 tabular-nums">
                                            {formatMoney(
                                                expense.amount,
                                                expense.currency,
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            {expense.spent_on
                                                ? formatDate(expense.spent_on)
                                                : '—'}
                                        </td>
                                        <td className="px-3 py-2 text-right">
                                            {expense.receipt_url ? (
                                                <a
                                                    href={expense.receipt_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="inline-flex text-primary"
                                                    aria-label="View receipt"
                                                >
                                                    <Receipt className="size-4" />
                                                </a>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                        <td className="px-3 py-2 text-right">
                                            <div className="flex justify-end gap-1">
                                                {expense.status === 'pending' &&
                                                    canApprove && (
                                                        <ActionIconButton
                                                            icon={<Check />}
                                                            label={`Approve expense for ${expense.asset_name ?? `expense ${expense.id}`}`}
                                                            color="edit"
                                                            onClick={() =>
                                                                router.post(
                                                                    approveExpense(
                                                                        expense.id,
                                                                    ).url,
                                                                )
                                                            }
                                                        />
                                                    )}
                                                {expense.status ===
                                                    'approved' &&
                                                    canDelete && (
                                                        <ActionIconButton
                                                            icon={
                                                                <BadgeCheck />
                                                            }
                                                            label={`Mark expense for ${expense.asset_name ?? `expense ${expense.id}`} paid`}
                                                            color="edit"
                                                            onClick={() =>
                                                                router.post(
                                                                    payExpense(
                                                                        expense.id,
                                                                    ).url,
                                                                )
                                                            }
                                                        />
                                                    )}
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={edit({
                                                            expense: expense.id,
                                                        })}
                                                        aria-label={`Edit expense for ${expense.asset_name}`}
                                                    >
                                                        <SquarePen className="size-4" />
                                                    </Link>
                                                </Button>
                                                {canDelete && (
                                                    <ActionIconButton
                                                        icon={<Trash2 />}
                                                        label={`Delete expense for ${expense.asset_name ?? `expense ${expense.id}`}`}
                                                        color="danger"
                                                        disabledReason={
                                                            !expense.deletable
                                                                ? 'Only its creator or the owner can delete this expense.'
                                                                : null
                                                        }
                                                        onClick={() =>
                                                            setDeleteTarget(
                                                                expense,
                                                            )
                                                        }
                                                    />
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination
                    currentPage={expenses.current_page}
                    lastPage={expenses.last_page}
                    label="expenses"
                    onChange={(page) =>
                        router.get(
                            expensesIndexRoute.url({
                                query: {
                                    page,
                                    category:
                                        category === 'all' ? '' : category,
                                    status: status === 'all' ? '' : status,
                                },
                            }),
                            {},
                            { preserveScroll: true },
                        )
                    }
                />

                {canDelete && deleteTarget !== null && (
                    <ConfirmDeleteOverlay
                        requirePassword={false}
                        open
                        onOpenChange={(open) => {
                            if (!open) {
                                setDeleteTarget(null);
                            }
                        }}
                        action={destroyExpense(deleteTarget.id).url}
                        title={`Delete expense for ${deleteTarget.asset_name ?? `expense ${deleteTarget.id}`}?`}
                        description="This expense moves to trash, where it can be restored or permanently deleted."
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
                        payload={{ module: 'expenses', ids: selectedIds }}
                        title={
                            selectedIds.length === 1
                                ? 'Delete this expense?'
                                : `Delete ${selectedIds.length} expenses?`
                        }
                        description="They move to trash, where they can be restored or permanently deleted."
                        submitLabel={
                            selectedIds.length === 1
                                ? 'Delete expense'
                                : `Delete ${selectedIds.length} expenses`
                        }
                        processingLabel="Deleting…"
                        onSuccess={() => {
                            setSelectedIds([]);
                            setBulkOpen(false);
                        }}
                    />
                )}
            </div>
        </>
    );
}

type OverlayApi = {
    get: (key: string) => string | null;
};

function RecurringCard({
    recurring,
    targets,
    categories,
    query,
    setOverlayParam,
    deleteTarget,
    setDeleteTarget,
}: {
    recurring: RecurringTemplate[];
    targets: {
        properties: TargetOption[];
        land_parcels: TargetOption[];
    };
    categories: string[];
    query: OverlayApi;
    setOverlayParam: (
        key: string,
        value: string | null,
        options?: { replace?: boolean; only?: string[] },
    ) => void;
    deleteTarget: RecurringTemplate | null;
    setDeleteTarget: (target: RecurringTemplate | null) => void;
}) {
    const overlayValue = query.get('recurring');
    const editingTemplate =
        overlayValue !== null && overlayValue !== 'new'
            ? (recurring.find((t) => String(t.id) === overlayValue) ?? null)
            : null;
    const isOpen =
        overlayValue !== null &&
        (overlayValue === 'new' || editingTemplate !== null);

    const [assetType, setAssetType] = useState<'property' | 'land_parcel'>(
        'property',
    );
    const [assetId, setAssetId] = useState('');
    const [unitId, setUnitId] = useState('0');
    const [recCategory, setRecCategory] = useState('cleaning');
    const [recCurrency, setRecCurrency] = useState('KES');

    function closeSheets() {
        setOverlayParam('recurring', null, {
            replace: true,
            only: ['recurring'],
        });
    }

    function openCreate() {
        setAssetType('property');
        setAssetId('');
        setUnitId('0');
        setRecCategory('cleaning');
        setRecCurrency('KES');
        setOverlayParam('recurring', 'new');
    }

    function openEdit(template: RecurringTemplate) {
        setAssetType(template.expenseable_type);
        setAssetId(
            template.expenseable_id ? String(template.expenseable_id) : '',
        );
        setUnitId(template.unit_id ? String(template.unit_id) : '0');
        setRecCategory(template.category);
        setRecCurrency(template.currency ?? 'KES');
        setOverlayParam('recurring', String(template.id));
    }

    const assetOptions =
        assetType === 'property' ? targets.properties : targets.land_parcels;
    const selectedProperty =
        assetType === 'property'
            ? targets.properties.find((p) => String(p.id) === assetId)
            : undefined;

    return (
        <>
            <Card className="gap-3 p-4 sm:py-3">
                <div className="flex flex-wrap items-center gap-3">
                    <p className="min-w-0 flex-1 text-sm">
                        <span className="font-medium">Recurring costs</span>{' '}
                        <span className="text-muted-foreground">
                            {recurring.length === 0
                                ? 'Salaries and retainers post themselves every month — set one up once.'
                                : `${recurring.filter((t) => t.is_active).length} of ${recurring.length} active. Generated rows land approved.`}
                        </span>
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={openCreate}
                    >
                        <Plus className="size-4" />
                        New recurring
                    </Button>
                </div>
                {recurring.length > 0 && (
                    <ul className="grid gap-2">
                        {recurring.map((template) => (
                            <li
                                key={template.id}
                                className="flex flex-wrap items-center gap-2 text-sm"
                            >
                                <Badge
                                    variant={
                                        template.is_active
                                            ? 'success'
                                            : 'neutral'
                                    }
                                    className="capitalize"
                                >
                                    {template.is_active
                                        ? `Day ${template.day_of_month}`
                                        : 'Paused'}
                                </Badge>
                                <span className="min-w-0 flex-1">
                                    <span className="font-medium">
                                        {template.name}
                                    </span>{' '}
                                    <span className="text-muted-foreground">
                                        {formatMoney(
                                            template.amount,
                                            template.currency,
                                        )}
                                        {' · '}
                                        {template.asset_name ?? '—'}
                                        {template.last_generated_on
                                            ? ` · posted ${template.last_generated_on}`
                                            : ' · not posted yet'}
                                    </span>
                                </span>
                                <ActionIconButton
                                    icon={<SquarePen />}
                                    label={`Edit ${template.name}`}
                                    color="edit"
                                    onClick={() => openEdit(template)}
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        router.put(
                                            updateRecurring(template.id).url,
                                            { is_active: !template.is_active },
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                >
                                    {template.is_active ? 'Pause' : 'Resume'}
                                </Button>
                                <ActionIconButton
                                    icon={<Trash2 />}
                                    label={`Delete ${template.name}`}
                                    color="danger"
                                    onClick={() => setDeleteTarget(template)}
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            <ResponsiveOverlay
                open={isOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        closeSheets();
                    }
                }}
                title={
                    editingTemplate
                        ? `Edit ${editingTemplate.name}`
                        : 'New recurring cost'
                }
                description="Posts one approved expense every month, on the chosen day. Pause instead of deleting to keep the history."
                footer={
                    <OverlayFooter
                        onCancel={closeSheets}
                        actions={[
                            {
                                label: editingTemplate
                                    ? 'Save changes'
                                    : 'Create template',
                                form: 'recurring-expense-form',
                                type: 'submit',
                            },
                        ]}
                    />
                }
            >
                <Form
                    key={editingTemplate ? editingTemplate.id : 'new'}
                    id="recurring-expense-form"
                    {...(editingTemplate
                        ? updateRecurring.form(editingTemplate.id)
                        : storeRecurring.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={closeSheets}
                    className="grid gap-4 py-2"
                >
                    {({ errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="expenseable_type"
                                value={assetType}
                            />
                            <div className="grid gap-2">
                                <Label>Asset</Label>
                                <Select
                                    value={assetType}
                                    onValueChange={(v) => {
                                        setAssetType(
                                            v as 'property' | 'land_parcel',
                                        );
                                        setAssetId('');
                                        setUnitId('0');
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="property">
                                            Property
                                        </SelectItem>
                                        <SelectItem value="land_parcel">
                                            Land parcel
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-2">
                                <Label>
                                    {assetType === 'property'
                                        ? 'Property'
                                        : 'Land parcel'}
                                </Label>
                                <input
                                    type="hidden"
                                    name="expenseable_id"
                                    value={assetId}
                                />
                                <Select
                                    value={assetId}
                                    onValueChange={(v) => {
                                        setAssetId(v);
                                        setUnitId('0');
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pick one…" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {assetOptions.map((a) => (
                                            <SelectItem
                                                key={a.id}
                                                value={String(a.id)}
                                            >
                                                {a.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.expenseable_id} />
                            </div>
                            {assetType === 'property' && selectedProperty && (
                                <div className="grid gap-2">
                                    <Label>Unit (optional)</Label>
                                    <Select
                                        value={unitId}
                                        onValueChange={setUnitId}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="0">
                                                Whole property
                                            </SelectItem>
                                            {(selectedProperty.units ?? []).map(
                                                (u) => (
                                                    <SelectItem
                                                        key={u.id}
                                                        value={String(u.id)}
                                                    >
                                                        {u.name}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <input
                                        type="hidden"
                                        name="unit_id"
                                        value={unitId === '0' ? '' : unitId}
                                    />
                                    <InputError message={errors.unit_id} />
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="recurring-name">Name</Label>
                                <Input
                                    id="recurring-name"
                                    name="name"
                                    defaultValue={editingTemplate?.name ?? ''}
                                    placeholder="Caretaker salary"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label>Category</Label>
                                <input
                                    type="hidden"
                                    name="category"
                                    value={recCategory}
                                />
                                <Select
                                    value={recCategory}
                                    onValueChange={setRecCategory}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories.map((c) => (
                                            <SelectItem
                                                key={c}
                                                value={c}
                                                className="capitalize"
                                            >
                                                {c}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.category} />
                            </div>
                            <div className="grid grid-cols-2 gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="recurring-amount">
                                        Amount
                                    </Label>
                                    <Input
                                        id="recurring-amount"
                                        name="amount"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        defaultValue={
                                            editingTemplate?.amount ?? ''
                                        }
                                    />
                                    <InputError message={errors.amount} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Currency</Label>
                                    <input
                                        type="hidden"
                                        name="currency"
                                        value={recCurrency}
                                    />
                                    <Select
                                        value={recCurrency}
                                        onValueChange={setRecCurrency}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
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
                                <div className="grid gap-2">
                                    <Label htmlFor="recurring-day">
                                        Day of month
                                    </Label>
                                    <Input
                                        id="recurring-day"
                                        name="day_of_month"
                                        type="number"
                                        min="1"
                                        max="28"
                                        defaultValue={
                                            editingTemplate?.day_of_month ?? 1
                                        }
                                    />
                                    <InputError message={errors.day_of_month} />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="recurring-notes">Notes</Label>
                                <Textarea
                                    id="recurring-notes"
                                    name="notes"
                                    rows={2}
                                    defaultValue={editingTemplate?.notes ?? ''}
                                />
                                <InputError message={errors.notes} />
                            </div>
                        </>
                    )}
                </Form>
            </ResponsiveOverlay>

            {deleteTarget !== null && (
                <ConfirmDeleteOverlay
                        requirePassword={false}
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setDeleteTarget(null);
                        }
                    }}
                    action={destroyRecurring(deleteTarget.id).url}
                    title={`Delete ${deleteTarget.name}?`}
                    description="Its template goes away. Already-posted expenses stay on the books."
                    onSuccess={() => setDeleteTarget(null)}
                />
            )}
        </>
    );
}

function BudgetsCard({ budgets }: { budgets: BudgetRow[] }) {
    const [drafts, setDrafts] = useState<Record<number, string>>(
        Object.fromEntries(budgets.map((b) => [b.property_id, b.budget ?? ''])),
    );

    function save() {
        router.put(updateBudgets.url(), {
            budgets: budgets.map((b) => ({
                property_id: b.property_id,
                monthly_budget:
                    (drafts[b.property_id] ?? '').trim() === ''
                        ? null
                        : drafts[b.property_id],
            })),
        });
    }

    return (
        <Card className="gap-3 p-4 sm:py-3">
            <div className="flex flex-wrap items-center gap-3">
                <p className="min-w-0 flex-1 text-sm">
                    <span className="font-medium">Monthly budgets</span>{' '}
                    <span className="text-muted-foreground">
                        Spent counts approved and paid rows this month — pending
                        stays out until it is released.
                    </span>
                </p>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={save}
                >
                    Save budgets
                </Button>
            </div>
            <ul className="grid gap-2">
                {budgets.map((b) => (
                    <li
                        key={b.property_id}
                        className="flex flex-wrap items-center gap-2 text-sm"
                    >
                        <span className="min-w-0 flex-1 font-medium">
                            {b.property_name}
                        </span>
                        {b.over && <Badge variant="warning">Over budget</Badge>}
                        <span className="text-muted-foreground tabular-nums">
                            {formatMoney(b.spent_mtd, 'KES')} spent
                        </span>
                        <Input
                            type="number"
                            min="0"
                            step="0.01"
                            value={drafts[b.property_id] ?? ''}
                            onChange={(event) =>
                                setDrafts((current) => ({
                                    ...current,
                                    [b.property_id]: event.target.value,
                                }))
                            }
                            placeholder="No limit"
                            aria-label={`Monthly budget for ${b.property_name}`}
                            className="w-32"
                        />
                    </li>
                ))}
            </ul>
        </Card>
    );
}

ExpensesIndex.layout = {
    breadcrumbs: [{ title: 'Expenses' }],
};
