<?php

declare(strict_types=1);

namespace App\Actions\Handovers;

use App\Models\CashHandover;
use App\Models\Organization;
use App\Models\User;
use App\Services\Service;

/**
 * Mark a caretaker's daily close as seen by the owner. Acknowledging the
 * same row twice is harmless, so a double tap never errors.
 */
class AcknowledgeCashHandover extends Service
{
    public function handle(CashHandover $handover, User $actor, Organization $organization): CashHandover
    {
        abort_unless($handover->organization_id === $organization->id, 404);

        if ($handover->acknowledged_at !== null) {
            return $handover;
        }

        $handover->fill([
            'status' => CashHandover::STATUS_ACKNOWLEDGED,
            'acknowledged_by' => $actor->id,
            'acknowledged_at' => now(),
        ]);

        return $this->save($handover);
    }
}
