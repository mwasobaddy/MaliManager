<?php

namespace App\Http\Controllers;

use App\Models\DocumentShare;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Property;
use App\Services\CombinedOwnerStatementService;
use App\Services\InspectionReportPdfStore;
use App\Services\InspectionReportService;
use App\Services\OwnerStatementPdfStore;
use App\Services\OwnerStatementService;
use App\Services\StatementBrandingService;
use App\Services\TenantStatementService;
use App\Support\LeaseAgreementTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public, revocable document views. The token is the authorization; these
 * routes are not behind auth and do not read tenancy context.
 */
class SharedDocumentController extends Controller
{
    public function show(string $token): Response
    {
        $share = $this->resolve($token);
        $document = $share->shareable;

        if ($document instanceof Payment) {
            return Inertia::render('organisation/payments/receipt', [
                ...$this->receiptProps($document, false),
                'pdfUrl' => route('shared.documents.pdf', $share->token),
            ]);
        }

        if ($document instanceof Inspection && $share->kind === 'inspection_report') {
            return Inertia::render('shared/inspection-report', [
                ...$this->inspectionReportProps($document),
                'pdfUrl' => route('shared.documents.pdf', $share->token),
            ]);
        }

        if ($document instanceof Organization && $share->kind === 'owner_statement_combined') {
            return Inertia::render('shared/owner-statement-combined', [
                ...$this->combinedProps($document, (int) ($share->meta['year'] ?? now()->year), (int) ($share->meta['month'] ?? now()->month), false),
                'pdfUrl' => route('shared.documents.pdf', $share->token),
            ]);
        }

        if ($document instanceof Property && $share->kind === 'owner_statement') {
            return Inertia::render('shared/owner-statement', [
                ...$this->ownerStatementProps($document, (int) ($share->meta['year'] ?? now()->year), (int) ($share->meta['month'] ?? now()->month), false),
                'pdfUrl' => route('shared.documents.pdf', $share->token),
            ]);
        }

        if ($document instanceof Lease && $share->kind === 'statement') {
            return Inertia::render('shared/statement', [
                ...$this->statementProps($document, (int) ($share->meta['year'] ?? now()->year), (int) ($share->meta['month'] ?? now()->month), false),
                'pdfUrl' => route('shared.documents.pdf', $share->token),
            ]);
        }

        if ($document instanceof Lease) {
            return Inertia::render('shared/agreement', [
                ...$this->agreementProps($document, false),
                'pdfUrl' => route('shared.documents.pdf', $share->token),
            ]);
        }

        abort(404);
    }

    public function pdf(string $token): HttpResponse
    {
        $share = $this->resolve($token);
        $document = $share->shareable;

        if ($document instanceof Payment) {
            return Pdf::loadView('documents.receipt-pdf', $this->receiptProps($document, true))
                ->download('receipt-'.$document->id.'.pdf');
        }

        if ($document instanceof Inspection && $share->kind === 'inspection_report') {
            $store = app(InspectionReportPdfStore::class);
            $path = $store->path($document);

            return response($store->contents($path), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="inspection-'.$document->id.'.pdf"',
            ]);
        }

        if ($document instanceof Organization && $share->kind === 'owner_statement_combined') {
            $store = app(OwnerStatementPdfStore::class);
            $path = $store->combinedPath(
                $document,
                (int) ($share->meta['year'] ?? now()->year),
                (int) ($share->meta['month'] ?? now()->month),
            );

            return response($store->contents($path), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="owner-statement-combined-'.$document->id.'.pdf"',
            ]);
        }

        if ($document instanceof Property && $share->kind === 'owner_statement') {
            return Pdf::loadView('documents.owner-statement-pdf', $this->ownerStatementProps(
                $document,
                (int) ($share->meta['year'] ?? now()->year),
                (int) ($share->meta['month'] ?? now()->month),
                true,
            ))->download('owner-statement-'.$document->id.'.pdf');
        }

        if ($document instanceof Lease && $share->kind === 'statement') {
            return Pdf::loadView('documents.statement-pdf', $this->statementProps(
                $document,
                (int) ($share->meta['year'] ?? now()->year),
                (int) ($share->meta['month'] ?? now()->month),
                true,
            ))->download('statement-'.$document->id.'.pdf');
        }

        if ($document instanceof Lease) {
            return Pdf::loadView('documents.agreement-pdf', $this->agreementProps($document, true))
                ->download('agreement-'.$document->id.'.pdf');
        }

        abort(404);
    }

    private function resolve(string $token): DocumentShare
    {
        $share = DocumentShare::query()->where('token', $token)->firstOrFail();

        abort_unless($share->isActive(), 404);

        return $share;
    }

    /**
     * @return array<string, mixed>
     */
    private function receiptProps(Payment $payment, bool $withPdfBranding): array
    {
        $payment->loadMissing(['organization', 'lease.person', 'lease.occupant', 'lease.property.organization', 'lease.unit']);

        $organization = $payment->organization ?? $payment->lease?->property?->organization;
        $branding = $organization !== null
            ? app(StatementBrandingService::class)->forProperty($organization, $payment->lease?->property, $withPdfBranding)
            : null;

        return [
            'branding' => $branding,
            'paymentId' => $payment->id,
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectionReportProps(Inspection $inspection, bool $withPdfData = false): array
    {
        return app(InspectionReportService::class)->payload($inspection, $withPdfData, $withPdfData);
    }

    private function combinedProps(Organization $organization, int $year, int $month, bool $withPdfBranding): array
    {
        return app(CombinedOwnerStatementService::class)->forOrganization(
            $organization,
            $year,
            $month,
            [],
            $withPdfBranding,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function ownerStatementProps(Property $property, int $year, int $month, bool $withPdfBranding): array
    {
        $property->loadMissing('organization');

        return app(OwnerStatementService::class)->forProperty($property->organization, $property, $year, $month, $withPdfBranding);
    }

    /**
     * @return array<string, mixed>
     */
    private function statementProps(Lease $lease, int $year, int $month, bool $withPdfBranding): array
    {
        return app(TenantStatementService::class)->forLease($lease, $year, $month, $withPdfBranding);
    }

    /**
     * @return array<string, mixed>
     */
    private function agreementProps(Lease $lease, bool $withPdfBranding): array
    {
        $lease->loadMissing(['person', 'unit', 'property.organization']);

        $organization = $lease->property?->organization;

        return [
            'branding' => $organization !== null
                ? app(StatementBrandingService::class)->forProperty($organization, $lease->property, $withPdfBranding)
                : null,
            'agreementHtml' => LeaseAgreementTemplate::render((string) $lease->agreement_text, $lease),
            'tenantName' => $lease->person?->full_name ?? '—',
            'propertyName' => $lease->property?->name,
            'unitName' => $lease->unit?->name,
            'organizationName' => $lease->property?->organization?->name,
            'startsAt' => $lease->starts_at?->toDateString(),
            'endsAt' => $lease->ends_at?->toDateString(),
        ];
    }
}
