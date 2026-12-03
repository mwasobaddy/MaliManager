<?php

namespace App\Actions\Payments;

use App\Actions\Payments\Concerns\PaymentHelpers;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\Service;
use Illuminate\Database\UniqueConstraintViolationException;

class CreatePayment extends Service
{
    use PaymentHelpers;

    public function handle(User $actor, int $organizationId, array $data): Payment
    {
        $clientUuid = $data['client_uuid'] ?? null;

        if ($clientUuid !== null) {
            $existing = Payment::query()
                ->where('organization_id', $organizationId)
                ->where('client_uuid', $clientUuid)
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return $this->transaction(function () use ($actor, $organizationId, $data, $clientUuid) {
                $lease = app(PaymentService::class)->resolveLease($data + ['organization_id' => $organizationId]);

                $payment = new Payment([
                    'client_uuid' => $clientUuid,
                    'tenant_id' => $this->tenantId(),
                    'organization_id' => $organizationId,
                    'lease_id' => $lease->id,
                    'occupant_id' => $lease->occupant_id,
                    'amount' => $data['amount'],
                    'currency' => $data['currency'] ?? 'KES',
                    'paid_on' => $data['paid_on'],
                    'recorded_offline_at' => $data['recorded_offline_at'] ?? null,
                    'period_start' => $data['period_start'] ?? null,
                    'period_end' => $data['period_end'] ?? null,
                    'method' => $data['method'],
                    'reference' => $data['reference'] ?? null,
                    'status' => $data['status'] ?? 'received',
                    'type' => $data['type'] ?? 'rent',
                    'notes' => $data['notes'] ?? null,
                    'mpesa_receipt' => $data['mpesa_receipt'] ?? null,
                    'deposit_refund_id' => $data['deposit_refund_id'] ?? null,
                    'created_by' => $actor->id,
                ]);

                return $this->save($payment);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // A concurrent replay won the race: return the row it created.
            if ($clientUuid !== null) {
                $existing = Payment::query()
                    ->where('organization_id', $organizationId)
                    ->where('client_uuid', $clientUuid)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }
}
