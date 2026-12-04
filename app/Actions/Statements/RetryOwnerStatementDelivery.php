<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Jobs\SendOwnerStatementJob;
use App\Models\Organization;
use App\Models\OwnerStatementDelivery;
use App\Services\Service;

class RetryOwnerStatementDelivery extends Service
{
    public function handle(OwnerStatementDelivery $delivery, Organization $organization): OwnerStatementDelivery
    {
        abort_unless($delivery->organization_id === $organization->id, 404);
        abort_if($delivery->status === OwnerStatementDelivery::STATUS_SENT, 422, 'This statement was already sent.');

        $delivery->fill([
            'status' => OwnerStatementDelivery::STATUS_QUEUED,
            'error' => null,
            'sent_at' => null,
        ])->save();

        SendOwnerStatementJob::dispatch($delivery->id);

        return $delivery;
    }
}
