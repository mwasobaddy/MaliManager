<?php

namespace App\Actions\Maintenance;

use App\Actions\Maintenance\Concerns\MaintenanceRequestHelpers;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Services\MaintenanceRequestService;
use App\Services\NotificationService;
use App\Services\Service;
use App\Support\MaintenanceSla;
use Carbon\CarbonImmutable;

class UpdateMaintenanceRequest extends Service
{
    use MaintenanceRequestHelpers;

    public function __construct(private NotificationService $notifications) {}

    public function handle(MaintenanceRequest $request, User $actor, array $data): MaintenanceRequest
    {
        return $this->transaction(function () use ($request, $data, $actor) {
            $statusChanged = isset($data['status']) && $data['status'] !== $request->status;

            if (isset($data['status']) && $data['status'] !== $request->status) {
                abort_unless(
                    app(MaintenanceRequestService::class)->canTransition($request->status, $data['status']),
                    422,
                    "Cannot move a {$request->status} request to {$data['status']}.",
                );

                $request->status = $data['status'];

                if ($data['status'] === 'resolved') {
                    $request->resolved_at = now();
                    $request->resolution_notes = $data['resolution_notes'] ?? null;
                }
            }

            if (array_key_exists('priority', $data)) {
                $request->priority = $data['priority'];

                // A reprioritized open request gets a fresh deadline from the
                // new policy; resolved history keeps the deadline it had.
                if (! in_array($request->status, ['resolved', 'closed'], true)) {
                    $request->sla_due_at = MaintenanceSla::resolveDueAt(
                        (string) $data['priority'],
                        CarbonImmutable::now(),
                        is_array($request->organization?->settings) ? $request->organization->settings : null,
                    );
                }
            }

            if (array_key_exists('assigned_to', $data)) {
                $request->assigned_to = $data['assigned_to'] ?: null;

                if ($request->assigned_to !== null && $request->status === 'opened') {
                    $request->status = 'assigned';
                }
            }

            // Any staff update through this path counts as the first
            // response: a human has looked at the request.
            if ($request->responded_at === null) {
                $request->responded_at = now();
            }

            $saved = $this->save($request);

            if ($statusChanged) {
                $this->notifyRaiser($saved, $actor);
            }

            return $saved;
        });
    }

    private function notifyRaiser(MaintenanceRequest $request, User $actor): void
    {
        $request->loadMissing(['raiser', 'unit']);

        $raiser = $request->raiser;

        if ($raiser === null || (int) $raiser->id === (int) $actor->id) {
            return;
        }

        $locale = $this->notifications->normalizeLocale($raiser->locale);
        $unit = $request->unit?->name ?? '';
        $status = __('simple.tenant.maintenance_status.'.$request->status, [], $locale);

        $this->notifications->sendOperationalNotice(
            $raiser,
            __('simple.tenant.maintenance_subject', ['unit' => $unit], $locale),
            __('simple.tenant.maintenance_body', [
                'unit' => $unit,
                'status' => $status,
            ], $locale),
            route('searcher.maintenance.index'),
        );
    }
}
