<?php

use App\Enums\SubPermissionKey;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Property;
use App\Models\RecurringExpense;
use App\Models\SubPermission;
use App\Models\SubRole;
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

function recurringHttpOrg(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Recurring Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $org->properties()->create([
        'name' => 'Block A',
        'slug' => 'block-a-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    return [$org, $property];
}

function recurringUrl(Organization $org, string $path): string
{
    return "http://{$org->tenant->domains()->value('domain')}{$path}";
}

function recurringPayload(Property $property, array $overrides = []): array
{
    return [
        'expenseable_type' => 'property',
        'expenseable_id' => $property->id,
        'name' => 'Caretaker salary',
        'category' => 'cleaning',
        'amount' => '20000.00',
        'currency' => 'KES',
        'day_of_month' => 5,
        ...$overrides,
    ];
}

test('owner creates, pauses and deletes a recurring template', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = recurringHttpOrg($owner);

    $this->actingAs($owner)
        ->from(recurringUrl($org, '/expenses'))
        ->post(recurringUrl($org, '/expenses/recurring'), recurringPayload($property))
        ->assertRedirect();

    $template = RecurringExpense::where('organization_id', $org->id)->firstOrFail();
    expect($template->is_active)->toBeTrue();

    $this->actingAs($owner)->get(recurringUrl($org, '/expenses'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('recurring', 1)
            ->where('recurring.0.name', 'Caretaker salary'));

    $this->actingAs($owner)
        ->put(recurringUrl($org, "/expenses/recurring/{$template->id}"), ['is_active' => false])
        ->assertRedirect();
    expect($template->fresh()->is_active)->toBeFalse();

    $this->actingAs($owner)
        ->delete(recurringUrl($org, "/expenses/recurring/{$template->id}"), ['password' => 'password'])
        ->assertRedirect();
    expect(RecurringExpense::where('organization_id', $org->id)->count())->toBe(0);
});

test('record-only staff cannot manage recurring templates', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = recurringHttpOrg($owner);

    $role = SubRole::create([
        'organization_id' => $org->id,
        'name' => 'Collector',
        'slug' => 'collector-'.$org->id,
        'created_by' => $owner->id,
    ]);
    $role->subPermissions()->attach(
        SubPermission::where('key', SubPermissionKey::ExpenseRecord->value)->pluck('id')
    );
    $staff = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($staff->id, ['sub_role_id' => $role->id, 'status' => 'active']);

    $this->actingAs($staff)
        ->post(recurringUrl($org, '/expenses/recurring'), recurringPayload($property))
        ->assertRedirect();
    assertErrorToast();

    expect(RecurringExpense::where('organization_id', $org->id)->count())->toBe(0);
});
