<?php

namespace App\Http\Controllers\Searcher;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A tenant's printable receipt. Scoped by the person linked to the lease,
 * so one renter can never open another renter's payment.
 */
class PaymentReceiptController extends Controller
{
    public function show(Request $request, Payment $payment): Response
    {
        $user = $request->user();
        abort_if($user === null || $user->person_id === null, 403);

        $payment->loadMissing(['lease.person', 'lease.occupant', 'lease.property', 'lease.unit']);

        abort_unless(
            $payment->lease !== null
                && (int) $payment->lease->person_id === (int) $user->person_id,
            403,
        );

        return Inertia::render('organisation/payments/receipt', [
            'tenantName' => $payment->lease?->person?->full_name
                ?? $payment->lease?->occupant?->name
                ?? '—',
            'propertyName' => $payment->lease?->property?->name,
            'unitName' => $payment->lease?->unit?->name,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'paidOn' => $payment->paid_on?->toDateString(),
            'periodStart' => $payment->period_start?->toDateString(),
            'periodEnd' => $payment->period_end?->toDateString(),
            'method' => $payment->method,
            'reference' => $payment->reference,
            'status' => $payment->status,
            'notes' => $payment->notes,
        ]);
    }
}
