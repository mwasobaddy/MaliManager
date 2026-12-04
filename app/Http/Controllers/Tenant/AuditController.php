<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Audit\ExportAuditLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\AuditIndexRequest;
use App\Http\Requests\Tenant\AuditShowRequest;
use App\Http\Requests\Tenant\ExportAuditRequest;
use App\Models\Audit;
use App\Models\User;
use App\Services\AuditService;
use App\Services\StatementBrandingService;
use App\Support\TenancyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function __construct(private AuditService $service) {}

    public function index(AuditIndexRequest $request): Response
    {
        $tenantId = TenancyContext::tenantId();
        $organization = TenancyContext::organization();

        $filters = $this->service->filtersFromRequest($request);

        $audits = $this->service->query($filters, $tenantId)
            ->paginate(15)
            ->withQueryString();

        $audits->getCollection()->transform(fn (Audit $audit) => $this->service->transform($audit));

        return Inertia::render('organisation/audit/index', [
            'audits' => $audits,
            'filters' => $filters,
            'canExport' => true,
            'options' => [
                'events' => $this->service->distinctEvents($tenantId),
                'subjectTypes' => $this->service->distinctSubjectTypes($tenantId),
                'actors' => User::query()
                    ->whereHas('organizations', fn ($q) => $q->whereKey($organization->id))
                    ->orderBy('name')
                    ->get(['id', 'name', 'email'])
                    ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email]),
            ],
        ]);
    }

    public function show(AuditShowRequest $request, Audit $activity): Response
    {
        if ($activity->tenant_id !== TenancyContext::tenantId()) {
            abort(404);
        }

        return Inertia::render('organisation/audit/show', [
            'audit' => $this->service->transform($activity) + [
                'properties' => $activity->properties,
                'subject_type' => $activity->subject_type,
                'subject_id' => $activity->subject_id,
                'user_agent' => $activity->user_agent,
            ],
        ]);
    }

    public function export(ExportAuditRequest $request, ExportAuditLog $export): \Symfony\Component\HttpFoundation\Response
    {
        if ($request->string('format')->toString() === 'pdf') {
            return $this->pdf($request, $export);
        }

        $signed = $export->signed($request->toData());

        return response()->streamDownload(
            function () use ($signed): void {
                echo $signed['csv']->content;
            },
            $signed['csv']->filename,
            ['Content-Type' => 'text/csv', 'X-Export-Signature' => $signed['signature']],
        );
    }

    /**
     * Signed PDF export for the auditor's file: same rows as the CSV,
     * with the HMAC signature embedded so the pack stays verifiable.
     */
    public function pdf(ExportAuditRequest $request, ExportAuditLog $export): \Symfony\Component\HttpFoundation\Response
    {
        $signed = $export->signed($request->toData());
        $report = $export->rows($request->toData());

        $organization = TenancyContext::organization();

        $pdf = Pdf::loadView('reports.audit-log', [
            'organizationName' => $organization?->name,
            'branding' => $organization !== null
                ? app(StatementBrandingService::class)->forProperty($organization, null, true)
                : null,
            'generatedAt' => $signed['signed_at'],
            'signature' => $signed['signature'],
            'headers' => $report['headers'],
            'rows' => $report['rows'],
        ]);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="audit-log.pdf"',
            'X-Export-Signature' => $signed['signature'],
        ]);
    }

    /**
     * Read-only JSON feed of the same filtered rows for auditors:
     * machine-readable proof without the CSV round-trip.
     */
    public function data(ExportAuditRequest $request, ExportAuditLog $export): JsonResponse
    {
        $data = $request->toData();
        $report = $export->rows($data);

        return response()->json([
            'headers' => $report['headers'],
            'rows' => $report['rows'],
            'signature' => $export::signature($export->handle($data)->content),
            'signed_at' => now()->toDateTimeString(),
        ]);
    }
}
