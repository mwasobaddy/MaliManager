<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\DocumentSharing;
use App\Services\OwnerStatementService;
use App\Services\StaffService;
use App\Services\StatementBrandingService;
use App\Support\TenancyContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerStatementController extends Controller
{
    public function index(
        Request $request,
        OwnerStatementService $service,
        StatementBrandingService $branding,
    ): Response {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $year = $request->integer('year') ?: (int) now()->year;
        $month = $request->integer('month') ?: (int) now()->month;
        $payload = $service->forOrganization($request->user(), $organization, $year, $month);

        $properties = Property::query()
            ->whereIn('id', array_map(fn (array $statement): int => (int) $statement['property']['id'], $payload['statements']))
            ->get()
            ->keyBy('id');

        $sharing = app(DocumentSharing::class);

        $payload['statements'] = array_map(function (array $statement) use ($properties, $request, $year, $month, $sharing): array {
            $propertyId = $statement['property']['id'] ?? null;
            $property = $propertyId !== null ? $properties->get($propertyId) : null;

            if ($property === null) {
                return $statement;
            }

            $share = $sharing->forOwnerStatement($property, $year, $month, $request->user());

            return [
                ...$statement,
                'share_url' => $sharing->url($share),
                'pdf_url' => $sharing->pdfUrl($share),
                'revoke_url' => route('tenant.document-shares.revoke', $share),
            ];
        }, $payload['statements']);

        $isOwner = $request->user()->isOwnerOf($organization);
        $propertyIds = $isOwner
            ? $organization->properties()->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : array_values(array_map('intval', app(StaffService::class)->delegatedPropertyIds($request->user()->membershipFor($organization))));

        $payload['branding'] = $branding->optionsFor($organization, $propertyIds);
        $payload['can_manage_branding'] = $isOwner
            || $request->user()->hasSubPermission($organization, SubPermissionKey::PropertyEdit);
        $payload['can_manage_organization_branding'] = $isOwner;

        return Inertia::render('simple/owner-statements', $payload);
    }
}
