<?php

namespace App\Http\Controllers;

use App\Models\Lease;
use App\Models\Payment;
use App\Support\LeaseAgreementTemplate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public, signed document views. Authorization is the URL signature; these
 * routes are not behind auth and do not read tenancy context.
 */
class SharedDocumentController extends Controller
{
    public function receipt(Payment $payment): Response
    {
        $payment->loadMissing(['lease.person', 'lease.occupant', 'lease.property', 'lease.unit']);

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

    public function agreement(Lease $lease): Response
    {
        $lease->loadMissing(['person', 'unit', 'property.organization']);

        return Inertia::render('shared/agreement', [
            'agreementHtml' => LeaseAgreementTemplate::render((string) $lease->agreement_text, $lease),
            'tenantName' => $lease->person?->full_name ?? '—',
            'propertyName' => $lease->property?->name,
            'unitName' => $lease->unit?->name,
            'organizationName' => $lease->property?->organization?->name,
            'startsAt' => $lease->starts_at?->toDateString(),
            'endsAt' => $lease->ends_at?->toDateString(),
        ]);
    }
}
