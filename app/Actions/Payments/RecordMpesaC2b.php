<?php

namespace App\Actions\Payments;

use App\Models\Payment;
use App\Services\Service;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * Ingests one Safaricom C2B confirmation as a suspense payment. The row
 * starts life unlinked (lease_id null, status pending) keyed by the
 * M-Pesa TransID, which is UNIQUE: a retried callback resolves to the
 * existing row instead of double-posting. Auto-match runs inline so the
 * common case (phone + exact rent amount) clears without finance touching
 * it; anything ambiguous stays pending for the suspense queue.
 */
class RecordMpesaC2b extends Service
{
    use Concerns\PaymentHelpers;

    public function __construct(private readonly AutoMatchPayment $match) {}

    /**
     * @param  array{trans_id: string, amount: string, msisdn: ?string, bill_ref: ?string, sender: ?string, trans_time: ?string}  $data
     */
    public function handle(int $organizationId, array $data): Payment
    {
        $existing = Payment::query()
            ->where('organization_id', $organizationId)
            ->where('mpesa_receipt', $data['trans_id'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            $payment = $this->transaction(function () use ($organizationId, $data): Payment {
                $payment = new Payment([
                    'tenant_id' => $this->tenantId(),
                    'organization_id' => $organizationId,
                    'lease_id' => null,
                    'occupant_id' => null,
                    'amount' => $data['amount'],
                    'currency' => 'KES',
                    'paid_on' => $this->paidOn($data['trans_time']),
                    'method' => 'mpesa',
                    'reference' => $data['trans_id'],
                    'mpesa_receipt' => $data['trans_id'],
                    'mpesa_bill_ref' => $data['bill_ref'] ?? null,
                    'status' => 'pending',
                    'type' => 'rent',
                    'notes' => $this->notes($data),
                    'created_by' => null,
                ]);
                $this->save($payment);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent retry won the race: resolve to the winner.
            $payment = Payment::query()
                ->where('organization_id', $organizationId)
                ->where('mpesa_receipt', $data['trans_id'])
                ->firstOrFail();
        }

        $this->match->handle($payment->refresh(), $data['msisdn'], $data['bill_ref'] ?? null);

        return $payment->refresh();
    }

    private function paidOn(?string $transTime): string
    {
        if ($transTime === null || $transTime === '') {
            return today()->toDateString();
        }

        try {
            return Carbon::parse($transTime)->toDateString();
        } catch (\Throwable $exception) {
            Log::warning('C2B TransTime unparseable, using today.', ['trans_time' => $transTime]);

            return today()->toDateString();
        }
    }

    private function notes(array $data): ?string
    {
        $parts = array_filter([
            $data['sender'] !== null && $data['sender'] !== '' ? "From {$data['sender']}" : null,
            $data['msisdn'] !== null && $data['msisdn'] !== '' ? "MSISDN {$data['msisdn']}" : null,
            $data['bill_ref'] !== null && $data['bill_ref'] !== '' ? "BillRef {$data['bill_ref']}" : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }
}
