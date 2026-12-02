<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\PropertyAccessRequest;
use App\Http\Requests\Tenant\StorePropertyRequest;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyType;
use App\Services\DashboardService;
use App\Services\PropertyService;
use App\Services\StaffService;
use App\Support\AuthLanding;
use App\Support\SetupProgress;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PropertyController extends Controller
{
    public function index(PropertyAccessRequest $request): Response
    {
        $organization = TenancyContext::organization();

        $user = $request->user();

        $branchId = $request->integer('branch');
        $branch = $branchId > 0
            ? $organization->branches()->whereKey($branchId)->first()
            : null;

        $properties = $organization->properties()
            ->when(! $user->isOwnerOf($organization), fn ($query) => $query
                ->whereIn('id', app(StaffService::class)->delegatedPropertyIds($user->membershipFor($organization))))
            ->when($branch instanceof Branch, fn ($query) => $query->where('branch_id', $branch->id))
            ->with('branch:id,name')
            ->withCount('units')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (Property $property) => [
                'id' => $property->id,
                'name' => $property->name,
                'slug' => $property->slug,
                'city' => $property->city,
                'status' => $property->status,
                'units_count' => $property->units_count,
                'branch' => $property->branch?->only('id', 'name'),
            ]);

        return Inertia::render('organisation/properties/index', [
            'organization' => $organization->only('id', 'name', 'slug'),
            'is_owner' => $user->isOwnerOf($organization),
            'properties' => $properties,
            'branches' => $organization->branches()->orderBy('name')->get(['id', 'name'])->all(),
            'filters' => ['branch' => $branch?->id],
            'canCreateProperty' => ($user->isOwnerOf($organization)
                || $user->hasSubPermission($organization, SubPermissionKey::PropertyCreate))
                && $this->canCreateProperty($organization),
        ]);
    }

    public function create(PropertyAccessRequest $request): Response
    {
        $organization = TenancyContext::organization();

        $this->authorizePropertyMutation($request, $organization);

        $props = [
            'organization' => $organization->only('id', 'name', 'slug'),
            // Limits shown are the effective ones: paid limits inside trial
            // or subscription, free limits after expiry — so the form never
            // promises what enforcement will refuse.
            'plan' => [
                'properties_limit' => $organization->effectivePlan()?->properties_limit,
                'units_limit' => $organization->effectivePlan()?->units_limit,
            ],
            // The platform-wide catalog, not an organization-scoped one: the
            // catalog is central configuration. Only active types are offered —
            // a deactivated one is not something a new property should be
            // labelled with, and the select is the only gate here.
            'propertyTypes' => PropertyType::query()
                ->where('status', 'active')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'category', 'sort_order'])
                ->map(fn (PropertyType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'category' => $type->category->value,
                ])
                ->all(),
            'canCreateProperty' => ($request->user()->isOwnerOf($organization)
                || $request->user()->hasSubPermission($organization, SubPermissionKey::PropertyCreate))
                && $this->canCreateProperty($organization),
            // Branches the new asset can belong to; single-branch orgs skip
            // choosing (the form hides the select) and land on Main.
            'branches' => $organization->branches()->orderBy('name')->get(['id', 'name'])->all(),
            'defaultBranchId' => $organization->defaultBranch()->id,
            'setupProgress' => SetupProgress::forOrganization($organization),
        ];

        // The setup funnel stays inside SetupLayout: the same form renders
        // under `setup/property` (funnel chrome with the step panel) instead
        // of `organisation/properties/create` (app sidebar), so adding the
        // first asset never drops out of the onboarding flow.
        return Inertia::render(
            $request->boolean('setup') ? 'setup/property' : 'organisation/properties/create',
            $props,
        );
    }

    public function store(StorePropertyRequest $request, PropertyService $propertyService): RedirectResponse
    {
        $organization = TenancyContext::organization();

        $this->authorizePropertyMutation($request, $organization);

        if (! $this->canCreateProperty($organization)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Your current plan does not allow adding more properties.']);

            return back();
        }

        $property = $propertyService->create(
            $organization,
            $request->user(),
            $request->validated(),
        );

        if ($organization->usesSimpleV2() && ! $request->boolean('setup')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'House added.']);

            return redirect()->route('tenant.properties.index');
        }

        return redirect()->to(AuthLanding::property(
            $organization,
            $property->slug,
            $request,
        ))->with('status', 'Property created successfully.');
    }

    public function dashboard(PropertyAccessRequest $request, Property $property): Response
    {
        $this->authorizePropertyAccess($request, $property);

        $units = $property->units()
            ->orderBy('name')
            ->get()
            ->map(fn ($unit) => [
                'id' => $unit->id,
                'name' => $unit->name,
                'type' => $unit->type,
                'status' => $unit->status,
                'rent_amount' => $unit->rent_amount,
                'rent_frequency' => $unit->rent_frequency,
            ]);

        $year = $request->input('year') ? (int) $request->input('year') : null;
        $month = $request->input('month') ? (int) $request->input('month') : null;

        return Inertia::render('organisation/properties/dashboard', [
            'organization' => [
                ...TenancyContext::organization()->only('id', 'name', 'slug'),
                'currency' => TenancyContext::organization()->settings['currency'] ?? 'KES',
            ],
            'property' => [
                'id' => $property->id,
                'name' => $property->name,
                'slug' => $property->slug,
                'address' => $property->address,
                'city' => $property->city,
                'status' => $property->status,
            ],
            'units' => $units,
            'stats' => app(DashboardService::class)->propertyStats($property, $year, $month, $request->user()),
            'year' => $year,
            'month' => $month,
            'plan' => [
                'units_limit' => $property->organization->effectivePlan()?->units_limit,
            ],
            // Same catalogue as the units index: one admin-curated list.
            'unitTypes' => PropertyType::query()
                ->where('status', 'active')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->pluck('name')
                ->all(),
        ]);
    }

    private function canCreateProperty(Organization $organization): bool
    {
        $limit = $organization->effectivePlan()?->properties_limit;

        return $limit === null || $organization->properties()->count() < $limit;
    }

    /**
     * Staff may only access properties they are delegated to; owners
     * and admins can access every property in the organization.
     */
    private function authorizePropertyAccess(Request $request, Property $property): void
    {
        $user = $request->user();

        if ($user->isOwnerOf($property->organization)) {
            return;
        }

        $membership = $user->membershipFor($property->organization);

        if ($membership && in_array($property->id, app(StaffService::class)->delegatedPropertyIds($membership))) {
            return;
        }

        abort(403);
    }

    /**
     * Only users with the property.create permission (owners or staff
     * granted it) may create organization-level structure.
     */
    private function authorizePropertyMutation(Request $request, Organization $organization): void
    {
        if (! $request->user()->isOwnerOf($organization)
            && ! $request->user()->hasSubPermission($organization, SubPermissionKey::PropertyCreate)) {
            abort(403);
        }
    }
}
