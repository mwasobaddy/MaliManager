<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ReportIndexRequest;
use App\Http\Requests\Tenant\ReportRequest;
use App\Http\Requests\Tenant\UpdateReportSettingsRequest;
use App\Models\Branch;
use App\Models\Organization;
use App\Services\PropertyAccessService;
use App\Services\Reporting\ReportService;
use App\Support\InertiaRedirect;
use App\Support\TenancyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Organization-level reports: every dataset, each filterable by date range
 * and branch, exportable as CSV and printable via a chrome-free page.
 *
 * Access: organization owners always; staff need at least one of the
 * module manage keys the reports draw from. Staff only ever see their
 * delegated properties, whatever the dataset.
 */
class ReportController extends Controller
{
    private const MANAGE_KEYS = [
        'expense.manage',
        'maintenance.manage',
        'lease.manage',
        'occupant.manage',
    ];

    /**
     * Read-only keys that may view (and export) reports without managing
     * a module. Auditors land here: every dataset, zero writes.
     */
    private const READ_KEYS = [
        'audit.view',
    ];

    public function index(ReportIndexRequest $request): Response
    {
        $organization = $this->authorize($request);

        $branches = Branch::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('organisation/reports/index', [
            'types' => ReportService::TYPES,
            'branches' => $branches,
            'board_pack_frequency' => $organization->settings['board_pack_frequency'] ?? 'off',
        ]);
    }

    public function data(ReportRequest $request): JsonResponse
    {
        $organization = $this->authorize($request);
        [$type, $from, $to, $service] = $this->reportFor($request, $organization);

        return response()->json(['type' => $type] + $service->build($type, $from, $to));
    }

    public function csv(ReportRequest $request): StreamedResponse
    {
        $organization = $this->authorize($request);
        [$type, $from, $to, $service] = $this->reportFor($request, $organization);

        $report = $service->build($type, $from, $to);

        $filename = str_replace(' ', '-', strtolower($report['title']))
            .'-'.now()->toDateString().'.csv';

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');

            fputcsv($out, array_column($report['columns'], 'label'));

            foreach ($report['rows'] as $row) {
                fputcsv($out, array_values(array_intersect_key(
                    $row,
                    array_flip(array_column($report['columns'], 'key')),
                )));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function print(ReportRequest $request): Response
    {
        $organization = $this->authorize($request);
        [$type, $from, $to, $service] = $this->reportFor($request, $organization);

        $report = $service->build($type, $from, $to);

        return Inertia::render('organisation/reports/print', [
            'report' => $report,
            'organizationName' => TenancyContext::organization()?->name,
            'rangeLabel' => trim(($from ?? 'Beginning').' → '.($to ?? now()->toDateString())),
        ]);
    }

    /**
     * Board-pack cadence for the organization: off, weekly, or monthly.
     * Switching back on after a pause sends on the next due morning.
     */
    public function updateSettings(UpdateReportSettingsRequest $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_unless($organization !== null, 404);

        $settings = $organization->settings ?? [];
        $settings['board_pack_frequency'] = $request->validated()['board_pack_frequency'];
        $organization->settings = $settings;
        $organization->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Board pack schedule updated.',
        ]);

        return InertiaRedirect::to(route('tenant.reports.index'), $request);
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    /**
     * @return array{0: string, 1: ?string, 2: ?string, 3: ReportService}
     */
    private function reportFor(ReportRequest $request, Organization $organization): array
    {
        $validated = $request->validated();

        $branchId = $request->branchId();

        if ($branchId !== null) {
            abort_unless(
                Branch::query()->where('organization_id', $organization->id)->whereKey($branchId)->exists(),
                422,
                'Unknown branch.'
            );
        }

        $access = collect(app(PropertyAccessService::class)->organizationsWithProperties($request->user()))
            ->firstWhere('id', $organization->id);

        $service = app(ReportService::class, [
            'organizationId' => $organization->id,
            'propertyIds' => $request->user()->isOwnerOf($organization)
                ? null
                : collect($access['properties'] ?? [])->pluck('id')->all(),
            'parcelIds' => $request->user()->isOwnerOf($organization)
                ? null
                : collect($access['land_parcels'] ?? [])->pluck('id')->all(),
            'branchId' => $branchId,
        ]);

        return [
            $validated['type'],
            $validated['from'] ?? null,
            $validated['to'] ?? null,
            $service,
        ];
    }

    private function authorize(Request $request): Organization
    {
        $user = $request->user();
        $organization = TenancyContext::organization();

        abort_unless($user && $organization, 403);

        if ($user->isOwnerOf($organization)) {
            return $organization;
        }

        $membership = $user->membershipFor($organization);

        if (! $membership?->sub_role_id) {
            abort(403);
        }

        $held = $membership?->sub_role_id !== null && $membership->subRole
            ->subPermissions()
            ->pluck('key')
            ->intersect(array_merge(self::MANAGE_KEYS, self::READ_KEYS))
            ->isNotEmpty();

        abort_unless($held, 403);

        return $organization;
    }
}
