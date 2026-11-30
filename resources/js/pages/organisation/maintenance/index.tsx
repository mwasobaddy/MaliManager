import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Plus, Wrench } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BulkDeleteBar } from '@/components/bulk-delete-bar';
import ConfirmDeleteOverlay from '@/components/confirm-delete-overlay';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { formatDateTime } from '@/lib/format-date';
import {
    acknowledge as acknowledgeRequest,
    destroy as destroyRequest,
    store as storeRequest,
} from '@/routes/tenant/maintenance';
import { bulk as trashBulk } from '@/routes/tenant/trash';

type RequestRow = {
    id: number;
    title: string;
    description: string;
    property_name: string | null;
    unit_name: string | null;
    raised_by: string | null;
    assigned_to: number | null;
    assignee_name: string | null;
    status: string;
    priority: string;
    ai_priority: string | null;
    ai_reason: string | null;
    sla_due_at: string | null;
    is_overdue: boolean;
    escalation_level: number;
    escalated_at: string | null;
    acknowledged_at: string | null;
    resolution_notes: string | null;
    photo_count: number;
    allowed_transitions: string[];
    deletable: boolean;
};

type StaffOption = { id: number; name: string };

type BranchOption = { id: number; name: string };

type TargetOption = {
    id: number;
    name: string;
    units: { id: number; name: string }[];
};

type Props = {
    requests: {
        data: RequestRow[];
        current_page: number;
        last_page: number;
    };
    filters: {
        status: string;
        priority: string;
        branch: number | null;
        breach: boolean;
    };
    statuses: string[];
    priorities: string[];
    staff: StaffOption[];
    branches: BranchOption[];
    targets: TargetOption[];
    breach_count: number;
};

const priorityStyles: Record<string, string> = {
    low: 'bg-status-neutral-bg text-status-neutral-fg',
    medium: 'bg-status-info-bg text-status-info-fg',
    high: 'bg-status-warning-bg text-status-warning-fg',
    urgent: 'bg-status-danger-bg text-status-danger-fg',
};

export default function MaintenanceIndex({
    requests,
    filters,
    statuses,
    priorities,
    staff,
    branches,
    targets,
    breach_count,
}: Props) {
    const { context } = usePage().props;
    const canEdit = (context?.permissions ?? []).includes('maintenance.edit');
    const canDelete = (context?.permissions ?? []).includes(
        'maintenance.delete',
    );
    const canCreate = (context?.permissions ?? []).includes(
        'maintenance.create',
    );
    const propertySlug = context?.property?.slug ?? '';

    const { query, setOverlayParam } = useOverlayParam();

    const isCreateOpen = query.get('create') === 'new';
    const [logPropertyId, setLogPropertyId] = useState('');
    const [logUnitId, setLogUnitId] = useState('0');
    const [logPriority, setLogPriority] = useState('medium');

    function openCreate() {
        setLogPropertyId('');
        setLogUnitId('0');
        setLogPriority('medium');
        setOverlayParam('create', 'new');
    }

    function closeCreate() {
        setOverlayParam('create', null, { replace: true, only: ['requests'] });
    }

    // The delete modal builds its DELETE URL from the row, so the id travels
    // in the URL beside the mode rather than in component state.
    const deleteTargetId = Number(query.get('request'));
    const deleteTarget = requests.data.find(
        (request) => request.id === deleteTargetId,
    );
    const isDeleteOpen = query.get('mode') === 'delete' && !!deleteTarget;

    const [bulkOpen, setBulkOpen] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);

    // Selection never outlives the page: a refetch that drops a row also
    // drops its tick, so the bulk payload can only name visible rows.
    useEffect(() => {
        setSelectedIds((current) =>
            current.filter((id) =>
                requests.data.some((request) => request.id === id),
            ),
        );
    }, [requests.data]);

    // Resolving asks for notes inline instead of a native prompt: the notes
    // are part of the record, so they get a labelled field with validation.
    const [resolvingId, setResolvingId] = useState<number | null>(null);
    const [resolutionNotes, setResolutionNotes] = useState('');

    function submitResolve(item: RequestRow) {
        router.put(
            `/maintenance/${item.id}`,
            { status: 'resolved', resolution_notes: resolutionNotes },
            { preserveScroll: true },
        );
        setResolvingId(null);
        setResolutionNotes('');
    }

    const setFilter = (
        key: 'status' | 'priority' | 'branch',
        value: string,
    ) => {
        router.get(
            routesIndexUrl(),
            { [key]: value === 'all' ? '' : value },
            { preserveState: true, replace: true },
        );
    };

    const toggleBreaches = () => {
        router.get(
            routesIndexUrl(),
            { breach: filters.breach ? '' : '1' },
            { preserveState: true, replace: true },
        );
    };

    const routesIndexUrl = () => {
        // Built inline so every filter param survives.
        const params = new URLSearchParams();

        if (filters.status) {
            params.set('status', filters.status);
        }

        if (filters.priority) {
            params.set('priority', filters.priority);
        }

        if (filters.branch) {
            params.set('branch', String(filters.branch));
        }

        if (filters.breach) {
            params.set('breach', '1');
        }

        const query = params.toString();

        return `/maintenance${query ? `?${query}` : ''}`;
    };

    return (
        <>
            <Head title="Maintenance" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading
                        level="h1"
                        title="Maintenance"
                        description="Requests raised by occupants and staff across your properties."
                    />
                    <div className="flex gap-2">
                        <Select
                            value={filters.status || 'all'}
                            onValueChange={(v) => setFilter('status', v)}
                        >
                            <SelectTrigger className="w-40">
                                <SelectValue placeholder="Status" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All statuses
                                </SelectItem>
                                {statuses.map((s) => (
                                    <SelectItem key={s} value={s}>
                                        {s.replace('_', ' ')}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select
                            value={filters.priority || 'all'}
                            onValueChange={(v) => setFilter('priority', v)}
                        >
                            <SelectTrigger className="w-40">
                                <SelectValue placeholder="Priority" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All priorities
                                </SelectItem>
                                {priorities.map((p) => (
                                    <SelectItem
                                        key={p}
                                        value={p}
                                        className="capitalize"
                                    >
                                        {p}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {branches.length > 0 && (
                            <Select
                                value={
                                    filters.branch
                                        ? String(filters.branch)
                                        : 'all'
                                }
                                onValueChange={(v) => setFilter('branch', v)}
                            >
                                <SelectTrigger className="w-40">
                                    <SelectValue placeholder="Branch" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All branches
                                    </SelectItem>
                                    {branches.map((b) => (
                                        <SelectItem
                                            key={b.id}
                                            value={String(b.id)}
                                        >
                                            {b.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        <Button
                            type="button"
                            variant={filters.breach ? 'default' : 'outline'}
                            size="sm"
                            onClick={toggleBreaches}
                            aria-pressed={filters.breach}
                        >
                            Breaches
                            {breach_count > 0 && (
                                <span className="tabular-nums">
                                    {' '}
                                    · {breach_count}
                                </span>
                            )}
                        </Button>
                        {canCreate && (
                            <Button
                                type="button"
                                size="sm"
                                onClick={openCreate}
                            >
                                <Plus className="size-4" />
                                Log issue
                            </Button>
                        )}
                    </div>
                </div>

                <BulkDeleteBar
                    pageIds={requests.data.map((request) => request.id)}
                    selectedIds={selectedIds}
                    onSelectionChange={setSelectedIds}
                    onDelete={() => setBulkOpen(true)}
                    onClear={() => setSelectedIds([])}
                    canDelete={canDelete}
                    showSelectAll
                    noun="maintenance requests"
                />

                {requests.data.length === 0 ? (
                    <Empty
                        icon={<Wrench className="size-4" />}
                        title="No maintenance requests found"
                        description="Occupants and staff can raise requests from their maintenance pages."
                    />
                ) : (
                    <div className="space-y-3">
                        {requests.data.map((item) => (
                            <div
                                key={item.id}
                                data-test={`maintenance-${item.id}`}
                                className={
                                    selectedIds.includes(item.id)
                                        ? 'rounded-xl border border-input bg-muted/60 p-4'
                                        : 'rounded-xl border border-input p-4'
                                }
                            >
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-2">
                                            {canDelete && (
                                                <Checkbox
                                                    checked={selectedIds.includes(
                                                        item.id,
                                                    )}
                                                    onCheckedChange={() =>
                                                        setSelectedIds(
                                                            (current) =>
                                                                current.includes(
                                                                    item.id,
                                                                )
                                                                    ? current.filter(
                                                                          (
                                                                              id,
                                                                          ) =>
                                                                              id !==
                                                                              item.id,
                                                                      )
                                                                    : [
                                                                          ...current,
                                                                          item.id,
                                                                      ],
                                                        )
                                                    }
                                                    aria-label={`Select request ${item.title}`}
                                                />
                                            )}
                                            <span className="font-medium">
                                                {item.title}
                                            </span>
                                            <span
                                                className={`rounded px-1.5 py-0.5 text-xs capitalize ${priorityStyles[item.priority] ?? ''}`}
                                            >
                                                {item.priority}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className="capitalize"
                                            >
                                                {item.status.replace('_', ' ')}
                                            </Badge>
                                            {item.escalation_level > 0 && (
                                                <span className="rounded bg-status-warning-bg px-1.5 py-0.5 text-xs text-status-warning-fg">
                                                    Escalated L
                                                    {item.escalation_level}
                                                </span>
                                            )}
                                            {item.is_overdue && (
                                                <span className="rounded bg-status-danger-bg px-1.5 py-0.5 text-xs text-status-danger-fg">
                                                    Overdue
                                                </span>
                                            )}
                                            {item.photo_count > 0 && (
                                                <span className="text-xs text-muted-foreground">
                                                    {item.photo_count} photo
                                                    {item.photo_count > 1
                                                        ? 's'
                                                        : ''}
                                                </span>
                                            )}
                                        </div>
                                        <p className="mt-1 line-clamp-2 max-w-prose text-sm text-muted-foreground">
                                            {item.description}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Raised by {item.raised_by ?? '—'}
                                            {item.property_name
                                                ? ` · ${item.property_name}`
                                                : ''}
                                            {item.unit_name
                                                ? ` · ${item.unit_name}`
                                                : ''}
                                            {item.assignee_name
                                                ? ` · assigned to ${item.assignee_name}`
                                                : ''}
                                            {item.sla_due_at && (
                                                <>
                                                    {' '}
                                                    · due{' '}
                                                    {formatDateTime(
                                                        item.sla_due_at,
                                                    )}
                                                </>
                                            )}
                                        </p>
                                        {item.ai_priority !== null &&
                                            item.ai_priority !==
                                                item.priority && (
                                                <p
                                                    className="mt-1 text-xs text-muted-foreground"
                                                    title={
                                                        item.ai_reason ??
                                                        undefined
                                                    }
                                                >
                                                    Suggested priority:{' '}
                                                    <span className="font-medium capitalize">
                                                        {item.ai_priority}
                                                    </span>
                                                    {item.ai_reason
                                                        ? ` — ${item.ai_reason}`
                                                        : ''}
                                                </p>
                                            )}
                                    </div>

                                    <div className="flex shrink-0 items-center gap-2">
                                        {canEdit &&
                                            item.escalated_at !== null &&
                                            item.acknowledged_at === null &&
                                            !['resolved', 'closed'].includes(
                                                item.status,
                                            ) && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(
                                                            acknowledgeRequest(
                                                                item.id,
                                                            ).url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Acknowledge
                                                </Button>
                                            )}
                                        {canEdit && (
                                            <>
                                                <Wrench className="hidden size-4 text-muted-foreground sm:block" />
                                                <Select
                                                    value=""
                                                    onValueChange={(value) => {
                                                        if (!value) {
                                                            return;
                                                        }

                                                        router.put(
                                                            `/maintenance/${item.id}`,
                                                            {
                                                                assigned_to:
                                                                    Number(
                                                                        value,
                                                                    ),
                                                            },
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }}
                                                >
                                                    <SelectTrigger className="w-40">
                                                        <SelectValue placeholder="Assign to…" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {staff.map((member) => (
                                                            <SelectItem
                                                                key={member.id}
                                                                value={String(
                                                                    member.id,
                                                                )}
                                                            >
                                                                {member.name}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>

                                                {item.allowed_transitions
                                                    .length > 0 && (
                                                    <Select
                                                        value=""
                                                        onValueChange={(
                                                            value,
                                                        ) => {
                                                            if (!value) {
                                                                return;
                                                            }

                                                            if (
                                                                value ===
                                                                'resolved'
                                                            ) {
                                                                setResolvingId(
                                                                    item.id,
                                                                );
                                                                setResolutionNotes(
                                                                    item.resolution_notes ??
                                                                        '',
                                                                );

                                                                return;
                                                            }

                                                            router.put(
                                                                `/maintenance/${item.id}`,
                                                                {
                                                                    status: value,
                                                                },
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            );
                                                        }}
                                                    >
                                                        <SelectTrigger className="w-44">
                                                            <SelectValue placeholder="Move to…" />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {item.allowed_transitions.map(
                                                                (next) => (
                                                                    <SelectItem
                                                                        key={
                                                                            next
                                                                        }
                                                                        value={
                                                                            next
                                                                        }
                                                                    >
                                                                        {next ===
                                                                        'in_progress'
                                                                            ? 'Start work'
                                                                            : next
                                                                                  .charAt(
                                                                                      0,
                                                                                  )
                                                                                  .toUpperCase() +
                                                                              next.slice(
                                                                                  1,
                                                                              )}
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                )}
                                            </>
                                        )}

                                        {canDelete && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="text-status-danger"
                                                disabled={!item.deletable}
                                                title={
                                                    !item.deletable
                                                        ? 'Only its creator or the owner can delete this request.'
                                                        : undefined
                                                }
                                                onClick={() =>
                                                    setOverlayParam(
                                                        'mode',
                                                        'delete',
                                                        {
                                                            only: ['requests'],
                                                            keep: {
                                                                request: String(
                                                                    item.id,
                                                                ),
                                                            },
                                                        },
                                                    )
                                                }
                                            >
                                                Delete
                                            </Button>
                                        )}

                                        {!canEdit &&
                                            !canDelete &&
                                            propertySlug && (
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    <Link href={`/properties`}>
                                                        —
                                                    </Link>
                                                </Button>
                                            )}
                                    </div>
                                </div>

                                {resolvingId === item.id && (
                                    <form
                                        className="mt-3 flex flex-col gap-2 border-t border-border pt-3 sm:flex-row sm:items-end"
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            submitResolve(item);
                                        }}
                                    >
                                        <div className="grid flex-1 gap-1.5">
                                            <Label
                                                htmlFor={`resolution-notes-${item.id}`}
                                            >
                                                Resolution notes
                                            </Label>
                                            <Input
                                                id={`resolution-notes-${item.id}`}
                                                value={resolutionNotes}
                                                onChange={(event) =>
                                                    setResolutionNotes(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="What was done to fix it?"
                                                autoFocus
                                            />
                                        </div>
                                        <div className="flex gap-2">
                                            <Button
                                                type="button"
                                                variant="shadcndefault"
                                                size="sm"
                                                onClick={() => {
                                                    setResolvingId(null);
                                                    setResolutionNotes('');
                                                }}
                                            >
                                                Cancel
                                            </Button>
                                            <Button type="submit" size="sm">
                                                Resolve
                                            </Button>
                                        </div>
                                    </form>
                                )}
                            </div>
                        ))}
                    </div>
                )}

                <Pagination
                    currentPage={requests.current_page}
                    lastPage={requests.last_page}
                    label="requests"
                    onChange={(page) =>
                        router.get(
                            routesIndexUrl(),
                            { page },
                            { preserveScroll: true },
                        )
                    }
                />

                <ResponsiveOverlay
                    open={isCreateOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            closeCreate();
                        }
                    }}
                    title="Log an issue"
                    description="A photo and a unit is enough — the rest fills itself in."
                    footer={
                        <OverlayFooter
                            onCancel={closeCreate}
                            actions={[
                                {
                                    label: 'Log issue',
                                    form: 'maintenance-log-form',
                                    type: 'submit',
                                },
                            ]}
                        />
                    }
                >
                    <Form
                        key="maintenance-log-new"
                        id="maintenance-log-form"
                        {...storeRequest.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={closeCreate}
                        className="grid gap-4 py-2"
                        encType="multipart/form-data"
                    >
                        {({ errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="log-property">
                                        Property
                                    </Label>
                                    <input
                                        type="hidden"
                                        name="property_id"
                                        value={logPropertyId}
                                    />
                                    <Select
                                        value={logPropertyId}
                                        onValueChange={(value) => {
                                            setLogPropertyId(value);
                                            setLogUnitId('0');
                                        }}
                                    >
                                        <SelectTrigger id="log-property">
                                            <SelectValue placeholder="Pick a property…" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {targets.map((property) => (
                                                <SelectItem
                                                    key={property.id}
                                                    value={String(property.id)}
                                                >
                                                    {property.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.property_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="log-unit">Unit</Label>
                                    <input
                                        type="hidden"
                                        name="unit_id"
                                        value={
                                            logUnitId === '0' ? '' : logUnitId
                                        }
                                    />
                                    <Select
                                        value={logUnitId}
                                        onValueChange={setLogUnitId}
                                    >
                                        <SelectTrigger id="log-unit">
                                            <SelectValue placeholder="Whole property" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="0">
                                                Whole property
                                            </SelectItem>
                                            {(
                                                targets.find(
                                                    (property) =>
                                                        String(property.id) ===
                                                        logPropertyId,
                                                )?.units ?? []
                                            ).map((unit) => (
                                                <SelectItem
                                                    key={unit.id}
                                                    value={String(unit.id)}
                                                >
                                                    {unit.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.unit_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="log-title">
                                        What is it?{' '}
                                        <span className="font-normal text-muted-foreground">
                                            (optional — guessed from the
                                            description)
                                        </span>
                                    </Label>
                                    <Input
                                        id="log-title"
                                        name="title"
                                        placeholder="Leaking kitchen tap"
                                    />
                                    <InputError message={errors.title} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="log-description">
                                        Details
                                    </Label>
                                    <Textarea
                                        id="log-description"
                                        name="description"
                                        rows={3}
                                        placeholder="What is broken, and where exactly?"
                                    />
                                    <InputError message={errors.description} />
                                </div>
                                <div className="grid grid-cols-2 gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="log-priority">
                                            Priority
                                        </Label>
                                        <Select
                                            value={logPriority}
                                            onValueChange={setLogPriority}
                                        >
                                            <SelectTrigger id="log-priority">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {[
                                                    'low',
                                                    'medium',
                                                    'high',
                                                    'urgent',
                                                ].map((priority) => (
                                                    <SelectItem
                                                        key={priority}
                                                        value={priority}
                                                        className="capitalize"
                                                    >
                                                        {priority}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <input
                                            type="hidden"
                                            name="priority"
                                            value={logPriority}
                                        />
                                        <InputError message={errors.priority} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="log-photos">
                                            Photos{' '}
                                            <span className="font-normal text-muted-foreground">
                                                (up to 3)
                                            </span>
                                        </Label>
                                        <Input
                                            id="log-photos"
                                            name="photos[]"
                                            type="file"
                                            accept=".jpg,.jpeg,.png,.webp"
                                            multiple
                                        />
                                        <InputError message={errors.photos} />
                                    </div>
                                </div>
                            </>
                        )}
                    </Form>
                </ResponsiveOverlay>

                {canDelete && deleteTarget && (
                    <ConfirmDeleteOverlay
                        open={isDeleteOpen}
                        onOpenChange={(open) =>
                            !open &&
                            setOverlayParam('mode', null, {
                                replace: true,
                                only: ['requests'],
                                keep: { request: '' },
                            })
                        }
                        action={destroyRequest(deleteTarget.id).url}
                        title={`Delete “${deleteTarget.title}”?`}
                        description="The request and its notes are removed. Confirm with your password — this cannot be undone from the interface."
                    />
                )}

                {canDelete && bulkOpen && selectedIds.length > 0 && (
                    <ConfirmDeleteOverlay
                        open
                        onOpenChange={(open) => {
                            if (!open) {
                                setBulkOpen(false);
                            }
                        }}
                        action={trashBulk().url}
                        payload={{ module: 'maintenance', ids: selectedIds }}
                        title={
                            selectedIds.length === 1
                                ? 'Delete this request?'
                                : `Delete ${selectedIds.length} requests?`
                        }
                        description="They move to trash, where they can be restored or permanently deleted."
                        submitLabel={
                            selectedIds.length === 1
                                ? 'Delete request'
                                : `Delete ${selectedIds.length} requests`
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

MaintenanceIndex.layout = {
    breadcrumbs: [{ title: 'Maintenance' }],
};
