<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Statements\CloseStatementPeriod;
use App\Actions\Statements\QueueTenantStatements;
use App\Actions\Statements\ReopenStatementPeriod;
use App\Actions\Statements\RetryStatementDelivery;
use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateStatementBrandingRequest;
use App\Models\Lease;
use App\Models\StatementDelivery;
use App\Services\DocumentSharing;
use App\Services\StaffService;
use App\Services\StatementBrandingService;
use App\Services\StatementPeriodService;
use App\Services\StatementPreviewService;
use App\Services\TenantStatementService;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TenantStatementController extends Controller
{
    public function index(Request $request, TenantStatementService $service): Response
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $year = $request->integer('year') ?: (int) now()->year;
        $month = $request->integer('month') ?: (int) now()->month;
        $payload = $service->forOrganization($request->user(), $organization, $year, $month);

        $leases = Lease::query()
            ->whereIn('id', array_column($payload['statements'], 'lease_id'))
            ->get()
            ->keyBy('id');

        $payload['statements'] = array_map(function (array $statement) use ($leases, $request, $year, $month): array {
            $lease = $leases->get($statement['lease_id']);

            if ($lease === null) {
                return $statement;
            }

            $share = app(DocumentSharing::class)->forStatement($lease, $year, $month, $request->user());

            return [
                ...$statement,
                'share_id' => $share->id,
                'share_url' => app(DocumentSharing::class)->url($share),
                'pdf_url' => app(DocumentSharing::class)->pdfUrl($share),
                'revoke_url' => route('tenant.document-shares.revoke', $share),
            ];
        }, $payload['statements']);

        $payload['can_send'] = $request->user()->isOwnerOf($organization)
            || $request->user()->hasSubPermission($organization, SubPermissionKey::PaymentManage);

        $payload['deliveries'] = StatementDelivery::query()
            ->where('organization_id', $organization->id)
            ->where('year', $year)
            ->where('month', $month)
            ->with(['lease.person:id,first_name,last_name', 'lease.unit:id,name'])
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (StatementDelivery $delivery): array => [
                'id' => $delivery->id,
                'tenant_name' => $delivery->lease?->person?->full_name ?? 'Tenant',
                'unit_name' => $delivery->lease?->unit?->name,
                'status' => $delivery->status,
                'channel' => $delivery->channel,
                'error' => $delivery->error,
                'attempts' => $delivery->attempts,
                'sent_at' => $delivery->sent_at?->toDateTimeString(),
            ])
            ->all();

        $payload['settings'] = [
            'auto_send' => (bool) ($organization->settings['statement_auto_send'] ?? false),
            'send_day' => (int) ($organization->settings['statement_send_day'] ?? 1),
        ];

        $isOwner = $request->user()->isOwnerOf($organization);
        $propertyIds = $isOwner
            ? $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : array_values(array_map('intval', app(StaffService::class)->delegatedPropertyIds($request->user()->membershipFor($organization))));

        $period = app(StatementPeriodService::class)->periodFor($organization, $year, $month);
        $hasLaterClose = app(StatementPeriodService::class)->hasClosedAfter($organization->id, $year, $month);

        $payload['period_meta'] = [
            'status' => $period?->isClosed() === true ? 'closed' : 'open',
            'closed_at' => $period?->closed_at?->toDateTimeString(),
            'closed_by' => $period?->isClosed() === true ? $period->closer?->name : null,
            'can_close' => $isOwner
                && $period?->isClosed() !== true
                && ! $hasLaterClose
                && app(StatementPeriodService::class)->monthHasEnded($year, $month),
            'can_reopen' => $isOwner && $period?->isClosed() === true && ! $hasLaterClose,
            'can_bulk_close' => $isOwner,
        ];

        $payload['close_preview'] = app(StatementPreviewService::class)->forOrganization($request->user(), $organization, $year, $month);
        $payload['branding'] = app(StatementBrandingService::class)->optionsFor($organization, $propertyIds);
        $payload['can_manage_branding'] = $isOwner
            || $request->user()->hasSubPermission($organization, SubPermissionKey::PropertyEdit);
        $payload['can_manage_organization_branding'] = $isOwner;

        return Inertia::render('simple/statements', $payload);
    }

    public function send(Request $request, QueueTenantStatements $queue): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $result = $queue->handle(
            $request->user(),
            $organization,
            (int) $validated['year'],
            (int) $validated['month'],
        );

        Inertia::flash('toast', [
            'type' => $result['queued'] > 0 ? 'success' : 'warning',
            'message' => "{$result['queued']} statement".($result['queued'] === 1 ? '' : 's').' queued'
                .($result['skipped'] > 0 ? ", {$result['skipped']} skipped (no contact)." : '.'),
        ]);

        return back();
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $validated = $request->validate([
            'auto_send' => ['required', 'boolean'],
            'send_day' => ['required', 'integer', 'min:1', 'max:28'],
        ]);

        $settings = $organization->settings ?? [];
        $settings['statement_auto_send'] = (bool) $validated['auto_send'];
        $settings['statement_send_day'] = (int) $validated['send_day'];
        $organization->settings = $settings;
        $organization->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Statement schedule saved.']);

        return back();
    }

    public function closePeriod(Request $request, CloseStatementPeriod $close): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $result = $close->handle(
            $request->user(),
            $organization,
            (int) $validated['year'],
            (int) $validated['month'],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Month closed. '.$result['snapshots'].' statement'.($result['snapshots'] === 1 ? '' : 's').' frozen.',
        ]);

        return back();
    }

    public function closePeriods(Request $request, CloseStatementPeriod $close): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'from_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'from_month' => ['required', 'integer', 'min:1', 'max:12'],
            'to_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'to_month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $result = $close->handleRange(
            $request->user(),
            $organization,
            (int) $validated['from_year'],
            (int) $validated['from_month'],
            (int) $validated['to_year'],
            (int) $validated['to_month'],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result['months'].' month'.($result['months'] === 1 ? '' : 's')
                .' closed. '.$result['snapshots'].' statement'.($result['snapshots'] === 1 ? '' : 's').' frozen.'
                .($result['skipped'] !== [] ? ' Skipped: '.implode(', ', $result['skipped']).'.' : ''),
        ]);

        return back();
    }

    public function reopenPeriod(Request $request, ReopenStatementPeriod $reopen): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);
        abort_unless($request->user()->isOwnerOf($organization), 403);

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $reopen->handle(
            $request->user(),
            $organization,
            (int) $validated['year'],
            (int) $validated['month'],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Month reopened. Statements are live again.']);

        return back();
    }

    public function updateBranding(
        UpdateStatementBrandingRequest $request,
        StatementBrandingService $branding,
    ): RedirectResponse {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $validated = $request->validated();
        $property = $validated['target'] === 'property'
            ? $organization->properties()->whereKey($validated['property_id'])->firstOrFail()
            : null;

        if ($property === null && ! $request->user()->isOwnerOf($organization)) {
            abort(403);
        }

        $branding->update(
            $organization,
            $property,
            $validated,
            $request->file('logo'),
            $request->boolean('remove_logo'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Letterhead saved.']);

        return back();
    }

    public function retry(StatementDelivery $delivery, RetryStatementDelivery $retry): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $retry->handle($delivery, $organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Statement queued again.']);

        return back();
    }
}
