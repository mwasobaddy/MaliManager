<?php

namespace App\Actions\Payments;

use App\Models\Lease;
use App\Models\Payment;
use App\Services\Service;
use App\Services\StatementPeriodService;
use App\Support\PhoneNumber;

/**
 * Links an unlinked payment to its lease. A candidate is an active lease
 * in the same organization whose occupant's phone matches the sender and
 * whose rent equals the amount received (bcmath, 2dp). Exactly one
 * candidate auto-links and flips the payment to received; zero or
 * several leave it pending for the suspense queue. Partial payments
 * never auto-match — finance splits those by hand.
 *
 * @return array{matched: bool, candidates: int}
 */
class AutoMatchPayment extends Service
{
    public function __construct(private StatementPeriodService $periods) {}

    /**
     * @return array{matched: bool, candidates: int}
     */
    public function handle(Payment $payment, ?string $msisdn = null, ?string $billRef = null): array
    {
        if ($payment->lease_id !== null || $payment->mpesa_receipt === null) {
            return ['matched' => false, 'candidates' => 0];
        }

        // Money from a closed month stays in suspense: linking it would
        // change a frozen statement. Finance reopens the month or allocates
        // it after reopening.
        if ($this->periods->isClosedForDate($payment->organization_id, $payment->paid_on)) {
            return ['matched' => false, 'candidates' => 0];
        }

        // The account number a tenant typed is the strongest signal: it is
        // chosen for the unit, not guessed from the sender's phone.
        if ($billRef !== null && trim($billRef) !== '') {
            $lease = $this->byBillRef($payment, $billRef);

            if ($lease !== null) {
                $this->link($payment, $lease);

                return ['matched' => true, 'candidates' => 1];
            }
        }

        $suffix = PhoneNumber::suffix(PhoneNumber::normalize($msisdn ?? $this->senderPhone($payment)));

        if ($suffix === null) {
            return ['matched' => false, 'candidates' => 0];
        }

        $candidates = Lease::query()
            ->where('organization_id', $payment->organization_id)
            ->where('status', 'active')
            ->with('person')
            ->get()
            ->filter(fn (Lease $lease): bool => $this->isCandidate($lease, $suffix, (string) $payment->amount))
            ->values();

        if ($candidates->count() !== 1) {
            return ['matched' => false, 'candidates' => $candidates->count()];
        }

        $this->link($payment, $candidates->first());

        return ['matched' => true, 'candidates' => 1];
    }

    private function byBillRef(Payment $payment, string $billRef): ?Lease
    {
        $reference = strtoupper(trim($billRef));

        $leases = Lease::query()
            ->where('organization_id', $payment->organization_id)
            ->where('status', 'active')
            ->with(['unit:id,name', 'person:id,first_name,last_name,phone'])
            ->get()
            ->filter(fn (Lease $lease): bool => strtoupper(trim((string) $lease->unit?->name)) === $reference)
            ->values();

        return $leases->count() === 1 ? $leases->first() : null;
    }

    private function link(Payment $payment, Lease $lease): void
    {
        $this->transaction(function () use ($payment, $lease): void {
            $payment->fill([
                'lease_id' => $lease->id,
                'occupant_id' => $lease->occupant_id,
                'status' => 'received',
            ]);
            $this->save($payment);
        });
    }

    private function isCandidate(Lease $lease, string $suffix, string $amount): bool
    {
        if (bccomp(number_format((float) $lease->rent_amount, 2, '.', ''), $amount, 2) !== 0) {
            return false;
        }

        $phone = $lease->person?->phone;

        if ($phone === null || $phone === '') {
            return false;
        }

        return PhoneNumber::suffix(PhoneNumber::normalize($phone)) === $suffix;
    }

    private function senderPhone(Payment $payment): ?string
    {
        $notes = $payment->notes ?? '';

        if (preg_match('/MSISDN\s+([+\d][\d\s\-]*)/', $notes, $matches) === 1) {
            return trim($matches[1]);
        }

        return null;
    }
}
