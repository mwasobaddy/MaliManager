<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Statements\SendTenantStatements;
use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Services\DocumentSharing;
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

        return Inertia::render('simple/statements', $payload);
    }

    public function send(Request $request, SendTenantStatements $send): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $result = $send->handle(
            $request->user(),
            $organization,
            (int) $validated['year'],
            (int) $validated['month'],
        );

        Inertia::flash('toast', [
            'type' => $result['sent'] > 0 ? 'success' : 'warning',
            'message' => "{$result['sent']} statement".($result['sent'] === 1 ? '' : 's').' sent'
                .($result['skipped'] > 0 ? ", {$result['skipped']} skipped (no contact)." : '.'),
        ]);

        return back();
    }
}
