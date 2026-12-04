<?php

declare(strict_types=1);

namespace App\Actions\Charges;

use App\Models\MeterReading;
use App\Models\Organization;
use App\Services\Service;

class DeleteMeterReading extends Service
{
    public function __construct(private RecomputeMeterReadingChain $recompute) {}

    public function handle(MeterReading $reading, Organization $organization): void
    {
        abort_unless($reading->organization_id === $organization->id, 404);

        $leaseId = (int) $reading->lease_id;
        $name = $reading->name;

        $this->transaction(function () use ($reading): void {
            $charge = $reading->charge;
            $reading->delete();

            if ($charge !== null) {
                $charge->delete();
            }
        });

        $this->recompute->handle($leaseId, $name);
    }
}
