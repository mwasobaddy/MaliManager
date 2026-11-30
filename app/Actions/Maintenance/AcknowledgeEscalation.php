<?php

namespace App\Actions\Maintenance;

use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Services\Service;

/**
 * Acknowledges an escalation: a human has seen the breach, so it leaves
 * the unacknowledged queue without resolving the underlying request.
 * Only escalated open requests can be acknowledged.
 */
class AcknowledgeEscalation extends Service
{
    public function handle(MaintenanceRequest $request, User $actor): MaintenanceRequest
    {
        abort_unless($request->escalated_at !== null && $request->acknowledged_at === null, 422, 'Nothing to acknowledge.');
        abort_if(in_array($request->status, ['resolved', 'closed'], true), 422, 'Resolved requests need no acknowledgement.');

        return $this->transaction(function () use ($request): MaintenanceRequest {
            $request->forceFill(['acknowledged_at' => now()]);
            $this->save($request);

            return $request->refresh();
        });
    }
}
