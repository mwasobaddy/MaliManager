<?php

namespace App\Http\Controllers\Searcher;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Models\Lease;
use App\Services\InspectionReportPdfStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tenant-facing inspection reports for the units they rent, with
 * self-service acknowledgement.
 */
class InspectionController extends Controller
{
    public function index(Request $request): Response
    {
        $unitIds = $this->unitIds($request);

        $inspections = Inspection::query()
            ->whereIn('unit_id', $unitIds)
            ->whereNotNull('ai_report')
            ->with(['property:id,name', 'unit:id,name'])
            ->orderByDesc('inspection_date')
            ->get()
            ->map(fn (Inspection $inspection): array => [
                'id' => $inspection->id,
                'title' => $inspection->title,
                'property_name' => $inspection->property?->name,
                'unit_name' => $inspection->unit?->name,
                'inspection_date' => $inspection->inspection_date?->toDateString(),
                'overall_condition' => $inspection->ai_report['overall_condition'] ?? null,
                'acknowledged_at' => $inspection->acknowledged_at?->toDateString(),
                'acknowledged_by_name' => $inspection->acknowledged_by_name,
                'acknowledgement_notes' => $inspection->acknowledgement_notes,
            ]);

        return Inertia::render('searcher/inspections', ['inspections' => $inspections]);
    }

    public function acknowledge(Request $request, Inspection $inspection): RedirectResponse
    {
        abort_unless(in_array($inspection->unit_id, $this->unitIds($request), true), 404);
        abort_if($inspection->ai_report === null, 404);

        $validated = $request->validate([
            'acknowledged_by_name' => ['required', 'string', 'max:120'],
            'acknowledgement_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $inspection->forceFill([
            'acknowledged_by_name' => $validated['acknowledged_by_name'],
            'acknowledged_at' => $inspection->acknowledged_at ?? now(),
            'acknowledgement_notes' => $validated['acknowledgement_notes'] ?? null,
        ])->save();

        app(InspectionReportPdfStore::class)->forget($inspection);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Report acknowledged.']);

        return back();
    }

    /**
     * @return list<int>
     */
    private function unitIds(Request $request): array
    {
        $personId = $request->user()?->person_id;

        if ($personId === null) {
            return [];
        }

        return Lease::query()
            ->where('person_id', $personId)
            ->pluck('unit_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
