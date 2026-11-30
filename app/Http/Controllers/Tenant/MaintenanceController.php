<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Maintenance\AcknowledgeEscalation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\AcknowledgeMaintenanceRequest;
use App\Http\Requests\Tenant\DestroyMaintenanceRequest as DestroyRequest;
use App\Http\Requests\Tenant\LogMaintenanceRequest;
use App\Http\Requests\Tenant\MaintenanceIndexRequest;
use App\Http\Requests\Tenant\UpdateMaintenanceRequest;
use App\Jobs\TriageMaintenanceRequest;
use App\Models\Branch;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use App\Services\MaintenanceRequestService;
use App\Services\StaffService;
use App\Support\DeletionTier;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff-side maintenance workflow: org-wide list with status/priority
 * filters, assignment, status transitions, and deletion.
 */
class MaintenanceController extends Controller
{
    public function index(MaintenanceIndexRequest $request, MaintenanceRequestService $service): Response
    {
        $status = $request->string('status')->toString();
        $priority = $request->string('priority')->toString();
        $branchId = $request->integer('branch');
        $breachOnly = $request->boolean('breach');
        $organization = TenancyContext::organization();
        $actor = $request->user();

        $base = MaintenanceRequest::query()
            ->where('organization_id', $organization?->id)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($priority !== '', fn ($query) => $query->where('priority', $priority))
            ->when($branchId > 0, fn ($query) => $query->whereHas(
                'property',
                fn ($property) => $property->where('branch_id', $branchId)->where('organization_id', $organization?->id)
            ))
            ->when($breachOnly, fn ($query) => $query->breached())
            ->when(! $request->user()->isOwnerOf($organization), function ($query) use ($request, $organization) {
                $query->whereIn(
                    'property_id',
                    app(StaffService::class)->delegatedPropertyIds($request->user()->membershipFor($organization)),
                );
            });

        $requests = (clone $base)
            ->with(['unit:id,name', 'property:id,name', 'assignee:id,name', 'raiser:id,name'])
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (MaintenanceRequest $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'property_name' => $item->property?->name,
                'unit_name' => $item->unit?->name,
                'raised_by' => $item->raiser?->name,
                'assigned_to' => $item->assigned_to,
                'assignee_name' => $item->assignee?->name,
                'status' => $item->status,
                'priority' => $item->priority,
                'ai_priority' => $item->ai_priority,
                'ai_reason' => $item->ai_reason,
                'sla_due_at' => $item->sla_due_at?->toDateTimeString(),
                'is_overdue' => in_array($item->status, ['opened', 'assigned', 'in_progress'], true)
                    && $item->sla_due_at !== null
                    && $item->sla_due_at->isPast(),
                'escalation_level' => $item->escalation_level,
                'escalated_at' => $item->escalated_at?->toDateTimeString(),
                'acknowledged_at' => $item->acknowledged_at?->toDateTimeString(),
                'resolution_notes' => $item->resolution_notes,
                'photo_count' => $item->getMedia('photos')->count(),
                'allowed_transitions' => array_values($service->transitionsFrom($item->status)),
                'deletable' => DeletionTier::allows($actor, $item->organization, $item),
            ]);

        return Inertia::render('organisation/maintenance/index', [
            'requests' => $requests,
            'filters' => [
                'status' => $status,
                'priority' => $priority,
                'branch' => $branchId > 0 ? $branchId : null,
                'breach' => $breachOnly,
            ],
            'statuses' => MaintenanceRequest::STATUSES,
            'priorities' => MaintenanceRequest::PRIORITIES,
            'staff' => $this->staff(),
            'branches' => $this->branches(),
            'targets' => $this->targets($request->user(), $organization),
            'breach_count' => (clone $base)->breached()->count(),
        ]);
    }

    /**
     * Quick-log a request in the field: photo plus unit, everything else
     * defaulted. Title is derived when none is given; priority defaults
     * to medium. Triage runs after creation as an assist, never a gate.
     */
    public function store(LogMaintenanceRequest $request, MaintenanceRequestService $service): RedirectResponse
    {
        $organization = TenancyContext::organization()->refresh();
        $actor = $request->user();
        $data = $request->validated();

        if (! $actor->isOwnerOf($organization)) {
            $membership = $actor->membershipFor($organization);
            abort_unless($membership !== null, 403);

            $allowed = app(StaffService::class)->delegatedPropertyIds($membership);
            abort_unless(in_array((int) ($data['property_id'] ?? 0), $allowed, true), 403);
        }

        abort_if(empty($data['description']) && empty($data['photos']), 422, 'Describe the issue or attach a photo.');

        $record = $service->create($actor, (int) $organization->id, [
            'property_id' => $data['property_id'],
            'unit_id' => $data['unit_id'] ?? null,
            'title' => $data['title'] ?? $this->deriveTitle($data, $organization),
            'description' => $data['description'] ?? '',
            'priority' => $data['priority'] ?? 'medium',
        ]);

        foreach (array_slice($request->file('photos', []), 0, 3) as $photo) {
            $record->addMedia($photo)->toMediaCollection('photos');
        }

        TriageMaintenanceRequest::dispatch($record);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Issue logged.']);

        return redirect()->route('tenant.maintenance.index');
    }

    /**
     * Acknowledge an escalation: a human has seen the breach, so it leaves
     * the unacknowledged queue without resolving the request itself.
     */
    public function acknowledge(AcknowledgeMaintenanceRequest $request, MaintenanceRequest $record, AcknowledgeEscalation $acknowledge): RedirectResponse
    {
        $this->authorizeRecordAccess($request, $record);

        $acknowledge->handle($record, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Escalation acknowledged.']);

        return back();
    }

    /**
     * Derive a title from the description, falling back to the location.
     */
    private function deriveTitle(array $data, mixed $organization): string
    {
        $description = trim((string) ($data['description'] ?? ''));

        if ($description !== '') {
            return mb_substr($description, 0, 60);
        }

        $unitName = null;

        if (! empty($data['unit_id'])) {
            $unitName = Unit::query()
                ->where('organization_id', $organization?->id)
                ->whereKey((int) $data['unit_id'])
                ->value('name');
        }

        $propertyName = Property::query()
            ->where('organization_id', $organization?->id)
            ->whereKey((int) $data['property_id'])
            ->value('name');

        return 'Issue'.($unitName ? " at {$unitName}" : '').($propertyName ? " ({$propertyName})" : '');
    }

    public function update(UpdateMaintenanceRequest $updateRequest, MaintenanceRequest $record, MaintenanceRequestService $service): RedirectResponse
    {
        $this->authorizeRecordAccess($updateRequest, $record);

        $service->update($record, $updateRequest->user(), $updateRequest->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Request updated.']);

        return back();
    }

    public function destroy(DestroyRequest $destroyRequest, MaintenanceRequest $record, MaintenanceRequestService $service): RedirectResponse
    {
        $this->authorizeRecordAccess($destroyRequest, $record);

        abort_unless(DeletionTier::allows($destroyRequest->user(), $record->organization, $record), 403);

        $service->softDelete($record);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Request removed.']);

        return redirect()->route('tenant.maintenance.index');
    }

    /**
     * Staff may only touch requests on properties they are delegated to;
     * owners can work every property in the organization.
     */
    private function authorizeRecordAccess(Request $request, MaintenanceRequest $record): void
    {
        $organization = TenancyContext::organization();

        abort_if($record->organization_id !== $organization?->id, 403);

        if ($organization === null || $request->user()->isOwnerOf($organization)) {
            return;
        }

        abort_unless(
            $record->property_id !== null
                && in_array(
                    $record->property_id,
                    app(StaffService::class)->delegatedPropertyIds($request->user()->membershipFor($organization)),
                    true,
                ),
            403,
        );
    }

    /**
     * Properties the actor may log against, with their units for the
     * quick-log picker. Owners see the whole portfolio; staff see only
     * their delegated properties, mirroring record access.
     *
     * @return list<array{id: int, name: string, units: list<array{id: int, name: string}>}>
     */
    private function targets(mixed $actor, mixed $organization): array
    {
        if ($organization === null) {
            return [];
        }

        $query = Property::query()->where('organization_id', $organization->id);

        if (! $actor->isOwnerOf($organization)) {
            $query->whereIn(
                'id',
                app(StaffService::class)->delegatedPropertyIds($actor->membershipFor($organization))
            );
        }

        return $query
            ->orderBy('name')
            ->with('units:id,property_id,name')
            ->get(['id', 'name'])
            ->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
                'units' => $property->units->map(fn ($unit): array => ['id' => $unit->id, 'name' => $unit->name])->all(),
            ])
            ->all();
    }

    /**
     * Active organization members available for assignment.
     *
     * @return array<int, array{id: int, name: string}>
     */
    private function staff(): array
    {
        $organization = TenancyContext::organization();

        if (! $organization) {
            return [];
        }

        return User::query()
            ->whereHas('organizations', fn ($query) => $query
                ->whereKey($organization->id)
                ->where('organization_user.status', 'active'))
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->all();
    }

    /**
     * Organization branches for the branch filter. Branch scoping resolves
     * through the property, so no branch id is stored on requests.
     *
     * @return array<int, array{id: int, name: string}>
     */
    private function branches(): array
    {
        $organization = TenancyContext::organization();

        if (! $organization) {
            return [];
        }

        return Branch::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])
            ->all();
    }
}
