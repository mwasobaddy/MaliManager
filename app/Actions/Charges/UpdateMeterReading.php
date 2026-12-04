<?php

declare(strict_types=1);

namespace App\Actions\Charges;

use App\Models\MeterReading;
use App\Models\Organization;
use App\Models\User;
use App\Services\Service;

class UpdateMeterReading extends Service
{
    public function __construct(private RecomputeMeterReadingChain $recompute) {}

    /**
     * @param  array{current_reading: string|float, rate: string|float, read_on: string, is_reset?: bool}  $data
     */
    public function handle(MeterReading $reading, Organization $organization, User $actor, array $data): MeterReading
    {
        abort_unless($reading->organization_id === $organization->id, 404);

        $current = number_format((float) $data['current_reading'], 2, '.', '');
        $rate = number_format((float) $data['rate'], 2, '.', '');
        $readOn = (string) $data['read_on'];
        $isReset = (bool) ($data['is_reset'] ?? false);

        abort_if(
            MeterReading::query()
                ->where('lease_id', $reading->lease_id)
                ->where('name', $reading->name)
                ->whereDate('read_on', $readOn)
                ->whereKeyNot($reading->id)
                ->exists(),
            422,
            'A reading for that service and date already exists.',
        );

        $previous = $isReset
            ? '0.00'
            : (string) MeterReading::query()
                ->where('lease_id', $reading->lease_id)
                ->where('name', $reading->name)
                ->whereKeyNot($reading->id)
                ->where(function ($query) use ($readOn, $reading): void {
                    $query->whereDate('read_on', '<', $readOn)
                        ->orWhere(function ($sameDay) use ($readOn, $reading): void {
                            $sameDay->whereDate('read_on', $readOn)
                                ->where('id', '<', $reading->id);
                        });
                })
                ->orderByDesc('read_on')
                ->orderByDesc('id')
                ->value('current_reading') ?? '0.00';

        abort_if(
            ! $isReset && bccomp($current, $previous, 2) === -1,
            422,
            'The current reading cannot be below the previous reading unless the meter was replaced.',
        );

        $reading->fill([
            'current_reading' => $current,
            'rate' => $rate,
            'read_on' => $readOn,
            'is_reset' => $isReset,
        ]);
        $this->save($reading);

        $this->recompute->handle((int) $reading->lease_id, $reading->name);

        return $reading->refresh();
    }
}
