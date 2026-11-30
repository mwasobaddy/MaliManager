<?php

use App\Models\Branch;
use App\Models\Delegation;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Plan;
use App\Models\Property;
use App\Models\SubPermission;
use App\Models\SubRole;
use App\Models\Unit;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function maintOrg(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Fix Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $org->properties()->create([
        'name' => 'Block A',
        'slug' => 'block-a-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'created_by' => $owner->id]);

    return [$org, $property, $unit];
}

function maintUrl(Organization $org, string $path): string
{
    return "http://{$org->tenant->domains()->value('domain')}{$path}";
}

function caretakerWith(Organization $org, User $owner, Property $delegated, array $keys): User
{
    $role = SubRole::create([
        'organization_id' => $org->id,
        'name' => 'Role '.Str::random(4),
        'slug' => 'role-'.$org->id.'-'.Str::random(4),
        'created_by' => $owner->id,
    ]);
    $role->subPermissions()->attach(SubPermission::whereIn('key', $keys)->pluck('id'));

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($staff->id, ['sub_role_id' => $role->id, 'status' => 'active']);

    $membership = OrganizationUser::where('organization_id', $org->id)->where('user_id', $staff->id)->firstOrFail();
    Delegation::create([
        'organization_id' => $org->id,
        'organization_user_id' => $membership->id,
        'delegatable_type' => Property::class,
        'delegatable_id' => $delegated->id,
        'created_by' => $owner->id,
    ]);

    return $staff;
}

function logPayload(Property $property, ?Unit $unit, array $overrides = []): array
{
    return [
        'property_id' => $property->id,
        'unit_id' => $unit?->id,
        'title' => 'Burst pipe',
        'description' => 'Water everywhere in the kitchen.',
        'priority' => 'high',
        ...$overrides,
    ];
}

test('caretaker logs an issue with defaults and stays in the loop', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property, $unit] = maintOrg($owner);
    $staff = caretakerWith($org, $owner, $property, ['maintenance.manage', 'maintenance.create', 'maintenance.edit']);

    $this->actingAs($staff)
        ->from(maintUrl($org, '/maintenance'))
        ->post(maintUrl($org, '/maintenance'), logPayload($property, $unit, ['title' => null, 'priority' => null]))
        ->assertRedirect(maintUrl($org, '/maintenance'));

    $request = MaintenanceRequest::where('organization_id', $org->id)->firstOrFail();
    expect($request->title)->toBe('Water everywhere in the kitchen.')
        ->and($request->priority)->toBe('medium')
        ->and($request->status)->toBe('opened')
        ->and($request->sla_due_at)->not->toBeNull();
});

test('quick-log without a property or outside delegation is refused', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property, $unit] = maintOrg($owner);
    $away = $org->properties()->create([
        'name' => 'Far Block',
        'slug' => 'far-block-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
    $staff = caretakerWith($org, $owner, $property, ['maintenance.manage', 'maintenance.create']);

    $this->actingAs($staff)
        ->from(maintUrl($org, '/maintenance'))
        ->post(maintUrl($org, '/maintenance'), logPayload($away, null))
        ->assertRedirect();
    assertErrorToast();

    expect(MaintenanceRequest::where('organization_id', $org->id)->count())->toBe(0);
});

test('breach and branch filters narrow the list', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property, $unit] = maintOrg($owner);

    $branch = Branch::create(['organization_id' => $org->id, 'name' => 'North', 'slug' => 'north']);
    $property->update(['branch_id' => $branch->id]);

    MaintenanceRequest::create([
        'organization_id' => $org->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Overdue tap',
        'description' => 'Drips all night.',
        'status' => 'assigned',
        'priority' => 'high',
        'sla_due_at' => now()->subDay(),
        'created_by' => $owner->id,
    ]);
    MaintenanceRequest::create([
        'organization_id' => $org->id,
        'property_id' => $property->id,
        'title' => 'Fine door',
        'description' => 'Squeaks a little.',
        'status' => 'assigned',
        'priority' => 'low',
        'sla_due_at' => now()->addWeek(),
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)->get(maintUrl($org, '/maintenance?breach=1'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.breach', true)
            ->has('requests.data', 1)
            ->where('requests.data.0.title', 'Overdue tap'));

    $this->actingAs($owner)->get(maintUrl($org, "/maintenance?branch={$branch->id}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('requests.data', 2));

    $this->actingAs($owner)->get(maintUrl($org, '/maintenance?branch=999999'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('requests.data', 0));
});

test('acknowledge clears the breach queue and respects the gate', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property, $unit] = maintOrg($owner);
    $staff = caretakerWith($org, $owner, $property, [
        'maintenance.manage', 'maintenance.create', 'maintenance.edit',
    ]);

    $request = MaintenanceRequest::create([
        'organization_id' => $org->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'title' => 'Burst main',
        'description' => 'Flooding.',
        'status' => 'assigned',
        'priority' => 'urgent',
        'sla_due_at' => now()->subHour(),
        'escalation_level' => 1,
        'escalated_at' => now()->subMinutes(30),
        'created_by' => $owner->id,
    ]);

    $this->actingAs($staff)
        ->post(maintUrl($org, "/maintenance/{$request->id}/acknowledge"))
        ->assertRedirect();
    expect($request->fresh()->acknowledged_at)->not->toBeNull();

    $this->actingAs($owner)->get(maintUrl($org, '/maintenance?breach=1'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('requests.data', 0));

    // Nothing left to acknowledge.
    $this->actingAs($staff)
        ->from(maintUrl($org, '/maintenance'))
        ->post(maintUrl($org, "/maintenance/{$request->id}/acknowledge"))
        ->assertRedirect();
    assertErrorToast();
});
