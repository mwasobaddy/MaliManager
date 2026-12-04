<?php

declare(strict_types=1);

namespace App\Actions\Statements;

use App\Models\Organization;
use App\Models\OwnerPayout;
use App\Models\Property;
use App\Models\User;
use App\Services\Service;

/**
 * Record or correct one owner payout. Multiple partial payouts per
 * property/month/currency are allowed.
 */
class RecordOwnerPayout extends Service
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, Organization $organization, Property $property, array $data): OwnerPayout
    {
        $payout = OwnerPayout::create([
            'organization_id' => $organization->id,
            'property_id' => $property->id,
            'year' => (int) $data['year'],
            'month' => (int) $data['month'],
            'currency' => strtoupper((string) $data['currency']),
            'amount' => number_format((float) $data['amount'], 2, '.', ''),
            'method' => (string) $data['method'],
            'reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : null,
            'status' => (string) ($data['status'] ?? OwnerPayout::STATUS_PAID),
            'paid_on' => filled($data['paid_on'] ?? null) ? (string) $data['paid_on'] : null,
            'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
            'created_by' => $actor->id,
        ]);

        activity()
            ->inLog('statements')
            ->performedOn($payout)
            ->causedBy($actor)
            ->withProperties(['amount' => $payout->amount, 'currency' => $payout->currency, 'status' => $payout->status])
            ->log('Recorded owner payout for '.$property->name);

        return $payout;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, OwnerPayout $payout, array $data): OwnerPayout
    {
        $payout->fill([
            'amount' => number_format((float) $data['amount'], 2, '.', ''),
            'method' => (string) $data['method'],
            'reference' => filled($data['reference'] ?? null) ? (string) $data['reference'] : null,
            'status' => (string) ($data['status'] ?? $payout->status),
            'paid_on' => filled($data['paid_on'] ?? null) ? (string) $data['paid_on'] : null,
            'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
        ]);
        $this->save($payout);

        activity()
            ->inLog('statements')
            ->performedOn($payout)
            ->causedBy($actor)
            ->withProperties(['amount' => $payout->amount, 'currency' => $payout->currency, 'status' => $payout->status])
            ->log('Updated owner payout for property #'.$payout->property_id);

        return $payout;
    }

    public function remove(User $actor, OwnerPayout $payout): void
    {
        activity()
            ->inLog('statements')
            ->performedOn($payout)
            ->causedBy($actor)
            ->withProperties(['amount' => $payout->amount, 'currency' => $payout->currency])
            ->log('Deleted owner payout for property #'.$payout->property_id);

        $this->delete($payout);
    }
}
