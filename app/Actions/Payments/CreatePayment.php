<?php

namespace App\Actions\Payments;

use App\Actions\Handovers\ReconcileOfflineHandover;
use App\Actions\PaymentPlans\AllocatePaymentToPlan;
use App\Actions\Payments\Concerns\PaymentHelpers;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\Service;
use App\Services\StatementPeriodService;
use Illuminate\Database\UniqueConstraintViolationException;

class CreatePayment extends Service
{
    use PaymentHelpers;

    public function __construct(private StatementPeriodService $periods) {}

    public function handle(User $actor, int $organizationId, array $data): Payment
    {
        $this->periods->assertDateIsOpen($organizationId, $data['paid_on'] ?? null);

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
            $payment = $this->transaction(function () use ($actor, $organizationId, $data, $clientUuid) {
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

        if ($payment->wasRecentlyCreated) {
            app(AllocatePaymentToPlan::class)->handle($payment);

            if ($payment->recorded_offline_at !== null) {
                app(ReconcileOfflineHandover::class)->handle($payment);
                $this->notifyOfflineSync($payment, $organizationId);
            }
        }

        return $payment;
    }

    private function notifyOfflineSync(Payment $payment, int $organizationId): void
    {
        $organization = Organization::query()->find($organizationId);

        if ($organization === null) {
            return;
        }

        $payment->loadMissing(['lease.person', 'lease.unit']);

        $tenant = $payment->lease?->person?->full_name ?? 'A tenant';
        $unit = $payment->lease?->unit?->name ?? 'unit';

        app(NotificationService::class)->notifyOwnersFor(
            $organization,
            fn (string $locale): array => [
                __('simple.tenant.offline_synced_subject', ['tenant' => $tenant], $locale),
                __('simple.tenant.offline_synced_body', [
                    'tenant' => $tenant,
                    'currency' => $payment->currency,
                    'amount' => $payment->amount,
                    'unit' => $unit,
                    'recorded_at' => $payment->recorded_offline_at?->toDateTimeString(),
                    'synced_at' => $payment->created_at?->toDateTimeString(),
                ], $locale),
            ],
            route('tenant.payments.index'),
        );
    }
}
