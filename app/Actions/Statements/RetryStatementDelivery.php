<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Jobs\SendTenantStatementJob;
use App\Models\Organization;
use App\Models\StatementDelivery;
use App\Services\Service;

class RetryStatementDelivery extends Service
{
    public function handle(StatementDelivery $delivery, Organization $organization): StatementDelivery
    {
        abort_unless($delivery->organization_id === $organization->id, 404);
        abort_if($delivery->status === StatementDelivery::STATUS_SENT, 422, 'This statement was already sent.');

        $delivery->fill([
            'status' => StatementDelivery::STATUS_QUEUED,
            'error' => null,
            'sent_at' => null,
        ])->save();

        SendTenantStatementJob::dispatch($delivery->id);

        return $delivery;
    }
}
