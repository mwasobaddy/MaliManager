<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Inspections\QueueInspectionReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\DestroyInspectionRequest;
use App\Http\Requests\Tenant\InspectionAccessRequest;
use App\Http\Requests\Tenant\StoreInspectionRequest;
use App\Jobs\SendInspectionReportJob;
use App\Models\Inspection;
use App\Models\InspectionReportDelivery;
use App\Models\Property;
use App\Services\InspectionReportPdfStore;
use App\Services\InspectionService;
use App\Services\StaffService;
use App\Services\StatementBrandingService;
use App\Support\DeletionTier;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;

/**
 * Unit inspections: photos + notes in, AI-generated condition report out.
 * Photos live under {org}/{property}/inspections/ via TenantPathGenerator.
 */
class InspectionController extends Controller
{
    public function index(InspectionAccessRequest $request, Property $property): Response
    {
        $this->authorize($request, $property);

        $inspections = Inspection::query()
            ->where('property_id', $property->id)
            ->with(['unit:id,name'])
            ->withCount('media')
            ->orderByDesc('inspection_date')
            ->get()
            ->map(fn (Inspection $inspection): array => [
                'id' => $inspection->id,
                'title' => $inspection->title,
                'unit_name' => $inspection->unit?->name,
                'inspection_date' => $inspection->inspection_date?->toDateString(),
                'photo_count' => $inspection->media_count,
                'has_report' => $inspection->ai_report !== null,
            ]);

        return Inertia::render('organisation/inspections/index', [
            'propertySlug' => $property->slug,
            'inspections' => $inspections,
        ]);
    }

    public function create(InspectionAccessRequest $request, Property $property): Response
    {
        $this->authorize($request, $property);

        return Inertia::render('organisation/inspections/create', [
            'units' => $property->units()->get(['id', 'name']),
        ]);
    }

    public function store(StoreInspectionRequest $request, Property $property, InspectionService $service): RedirectResponse
    {
        $this->authorize($request, $property);

        $inspection = $service->create(
            $property,
            $request->user(),
            $request->validated(),
            (array) ($request->validated()['photos'] ?? []),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inspection created.']);

        return redirect()->route('tenant.inspections.show', [$property, $inspection]);
    }

    public function show(InspectionAccessRequest $request, Property $property, Inspection $inspection): Response
    {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);

        $property->loadMissing('organization');

        return Inertia::render('organisation/inspections/show', [
            'propertySlug' => $property->slug,
            'branding' => $property->organization !== null
                ? app(StatementBrandingService::class)->forProperty($property->organization, $property)
                : null,
            'inspection' => [
                'id' => $inspection->id,
                'title' => $inspection->title,
                'unit_name' => $inspection->unit?->name,
                'inspection_date' => $inspection->inspection_date?->toDateString(),
                'notes' => $inspection->notes,
                'ai_report' => $inspection->ai_report,
                'report_generated_at' => $inspection->report_generated_at?->toDateTimeString(),
                'acknowledged_at' => $inspection->acknowledged_at?->toDateTimeString(),
                'acknowledged_by_name' => $inspection->acknowledged_by_name,
                'acknowledgement_notes' => $inspection->acknowledgement_notes,
                'photos' => $inspection->getMedia('photos')
                    ->sortBy(fn ($media): int => (int) ($media->getCustomProperty('sort_order') ?? 999))
                    ->values()
                    ->map(fn ($media) => [
                        'id' => $media->id,
                        'url' => $media->getUrl(),
                        'name' => $media->file_name,
                        'caption' => $media->getCustomProperty('caption'),
                        'sort_order' => (int) ($media->getCustomProperty('sort_order') ?? 0),
                    ])->all(),
            ],
            'deliveries' => InspectionReportDelivery::query()
                ->where('inspection_id', $inspection->id)
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(fn (InspectionReportDelivery $delivery): array => [
                    'id' => $delivery->id,
                    'run_id' => $delivery->run_id,
                    'channel' => $delivery->channel,
                    'address' => $delivery->address,
                    'status' => $delivery->status,
                    'error' => $delivery->error,
                    'attempts' => $delivery->attempts,
                    'sent_at' => $delivery->sent_at?->toDateTimeString(),
                ])->all(),
        ]);
    }

    public function sendReport(
        InspectionAccessRequest $request,
        Property $property,
        Inspection $inspection,
        QueueInspectionReport $queue,
    ): RedirectResponse {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);

        $result = $queue->handle($inspection);

        Inertia::flash('toast', [
            'type' => $result['queued'] > 0 ? 'success' : 'warning',
            'message' => $result['queued'].' report'.($result['queued'] === 1 ? '' : 's').' queued'
                .($result['skipped'] > 0 ? ', no recipient contact.' : '.'),
        ]);

        return back();
    }

    public function retryReportDelivery(
        InspectionAccessRequest $request,
        Property $property,
        Inspection $inspection,
        InspectionReportDelivery $delivery,
    ): RedirectResponse {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);
        abort_if($delivery->inspection_id !== $inspection->id, 404);
        abort_if($delivery->status === InspectionReportDelivery::STATUS_SENT, 422, 'This report was already sent.');

        $delivery->fill([
            'status' => InspectionReportDelivery::STATUS_QUEUED,
            'error' => null,
            'sent_at' => null,
        ])->save();

        SendInspectionReportJob::dispatch($delivery->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Report queued again.']);

        return back();
    }

    public function updatePhotos(
        InspectionAccessRequest $request,
        Property $property,
        Inspection $inspection,
    ): RedirectResponse {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);

        $validated = $request->validate([
            'photos' => ['required', 'array'],
            'photos.*.caption' => ['nullable', 'string', 'max:255'],
            'photos.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $media = $inspection->getMedia('photos')->keyBy('id');

        foreach ($validated['photos'] as $id => $values) {
            $item = $media->get((int) $id);

            if ($item === null) {
                continue;
            }

            $item->setCustomProperty('caption', $values['caption'] ?? null);
            $item->setCustomProperty('sort_order', (int) ($values['sort_order'] ?? 0));
            $item->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Photo details saved.']);

        return back();
    }

    public function resendInspectionRun(
        InspectionAccessRequest $request,
        Property $property,
        Inspection $inspection,
        string $run,
    ): RedirectResponse {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);

        $deliveries = InspectionReportDelivery::query()
            ->where('inspection_id', $inspection->id)
            ->where('run_id', $run)
            ->whereIn('status', [InspectionReportDelivery::STATUS_FAILED, InspectionReportDelivery::STATUS_SKIPPED])
            ->get();

        foreach ($deliveries as $delivery) {
            $delivery->fill([
                'status' => InspectionReportDelivery::STATUS_QUEUED,
                'error' => null,
                'sent_at' => null,
            ])->save();
            SendInspectionReportJob::dispatch($delivery->id);
        }

        Inertia::flash('toast', [
            'type' => $deliveries->isEmpty() ? 'warning' : 'success',
            'message' => $deliveries->count().' report'.($deliveries->count() === 1 ? '' : 's').' queued again.',
        ]);

        return back();
    }

    public function acknowledge(
        InspectionAccessRequest $request,
        Property $property,
        Inspection $inspection,
    ): RedirectResponse {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);

        $validated = $request->validate([
            'acknowledged_by_name' => ['required', 'string', 'max:120'],
            'acknowledged_at' => ['nullable', 'date'],
            'acknowledgement_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $inspection->forceFill([
            'acknowledged_by_name' => $validated['acknowledged_by_name'],
            'acknowledged_at' => $validated['acknowledged_at'] ?? now(),
            'acknowledgement_notes' => $validated['acknowledgement_notes'] ?? null,
        ])->save();

        app(InspectionReportPdfStore::class)->forget($inspection);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Acknowledgement recorded.']);

        return back();
    }

    public function reportPdf(
        InspectionAccessRequest $request,
        Property $property,
        Inspection $inspection,
    ): \Illuminate\Http\Response {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);
        abort_if($inspection->ai_report === null, 404);

        $store = app(InspectionReportPdfStore::class);
        $path = $store->path($inspection);

        return response($store->contents($path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="inspection-'.$inspection->id.'.pdf"',
        ]);
    }

    /**
     * Generate the AI condition report. Expected failures (no credential,
     * no photos, provider errors) degrade to a toast; unexpected ones bubble.
     */
    public function generateReport(InspectionAccessRequest $request, Property $property, Inspection $inspection, InspectionService $service): RedirectResponse
    {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);

        try {
            $service->generateReport($inspection, $request->user());

            Inertia::flash('toast', ['type' => 'success', 'message' => 'AI report generated.']);
        } catch (\RuntimeException $e) {
            // Domain-level failures (not configured, no photos).
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * Soft-delete an inspection. The photo files stay on disk, so a mistaken
     * delete can be recovered; `InspectionService::softDelete` owns the write.
     */
    public function destroy(DestroyInspectionRequest $request, Property $property, Inspection $inspection, InspectionService $service): RedirectResponse
    {
        $this->authorize($request, $property);
        abort_if($inspection->property_id !== $property->id, 403);

        abort_unless(DeletionTier::allows($request->user(), $property->organization, $inspection), 403);

        $service->softDelete($inspection);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inspection deleted.']);

        return redirect()->route('tenant.inspections.index', $property);
    }

    private static function reportSchema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'inspection_report',
            description: 'Structured property inspection report',
            properties: [
                new StringSchema('overall_condition', 'Overall condition: excellent, good, fair or poor'),
                new ArraySchema(
                    'areas',
                    'One entry per inspected area/photo',
                    new ObjectSchema(
                        'area',
                        'A single inspected area',
                        [
                            new StringSchema('area', 'Area name (e.g. Kitchen, Bathroom)'),
                            new StringSchema('condition', 'Condition: excellent, good, fair or poor'),
                            new StringSchema('issues', 'Issues observed, or none'),
                        ],
                        ['area', 'condition', 'issues'],
                    ),
                ),
                new ArraySchema(
                    'recommendations',
                    'Actionable follow-up recommendations',
                    new StringSchema('recommendation', 'A recommended action'),
                ),
            ],
            requiredFields: ['overall_condition', 'areas', 'recommendations'],
        );
    }

    private function authorize(Request $request, Property $property): void
    {
        $user = $request->user();
        $organization = TenancyContext::organization();

        abort_unless($user && $organization, 403);

        if ($user->isOwnerOf($organization)) {
            return;
        }

        $membership = $user->membershipFor($organization);

        if ($membership && in_array($property->id, app(StaffService::class)->delegatedPropertyIds($membership))) {
            return;
        }

        abort(403);
    }
}
