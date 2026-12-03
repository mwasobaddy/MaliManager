<?php

use App\Models\Delegation;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Plan;
use App\Models\Property;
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

function settingsOrganization(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Settings Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function settingsUrl(Organization $organization, string $path): string
{
    $domain = $organization->tenant->domains()->first()->domain;

    return "http://{$domain}{$path}";
}

function settingsProperty(Organization $organization, User $owner): Property
{
    return $organization->properties()->create([
        'name' => 'Settings House',
        'slug' => Str::slug('Settings House'),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
}

function settingsCaretaker(Organization $organization, Property $property, User $owner): User
{
    $caretaker = User::factory()->create(['onboarded_at' => now()]);
    $caretaker->organizations()->attach($organization->id, [
        'is_owner' => false,
        'sub_role_id' => $organization->subRoles()->where('slug', 'caretaker')->firstOrFail()->id,
        'status' => 'active',
    ]);

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $caretaker->id)
        ->firstOrFail();

    Delegation::create([
        'organization_id' => $organization->id,
        'organization_user_id' => $membership->id,
        'delegatable_type' => Property::class,
        'delegatable_id' => $property->id,
        'created_by' => $owner->id,
    ]);

    return $caretaker;
}

test('an owner can open workspace settings and switch to kiswahili', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = settingsOrganization($owner);
    settingsProperty($organization, $owner);

    $this->actingAs($owner)
        ->get(settingsUrl($organization, '/settings/workspace'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/settings')
            ->where('locale', 'en')
            ->where('can_manage_payments', true)
            ->where('can_switch_mode', true));

    $this->actingAs($owner)
        ->put(settingsUrl($organization, '/settings/workspace/locale'), [
            'locale' => 'sw',
        ])
        ->assertRedirect();

    expect($owner->fresh()->locale)->toBe('sw');

    $this->actingAs($owner)
        ->get(settingsUrl($organization, '/overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('locale', 'sw')
            ->where('translations', fn ($translations) => ($translations['nav.home'] ?? null) === 'Nyumbani'));
});

test('a caretaker can change language but not owner payment settings', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = settingsOrganization($owner);
    $property = settingsProperty($organization, $owner);
    $caretaker = settingsCaretaker($organization, $property, $owner);

    $this->actingAs($caretaker)
        ->get(settingsUrl($organization, '/settings/workspace'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/settings')
            ->where('can_manage_payments', false)
            ->where('can_manage_team', true)
            ->where('can_manage_charges', true)
            ->where('can_switch_mode', false));

    $this->actingAs($caretaker)
        ->put(settingsUrl($organization, '/settings/workspace/locale'), [
            'locale' => 'sw',
        ])
        ->assertRedirect();

    expect($caretaker->fresh()->locale)->toBe('sw')
        ->and($owner->fresh()->locale)->toBe('en');
});

test('an unsupported language is rejected', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = settingsOrganization($owner);

    $this->actingAs($owner)
        ->put(settingsUrl($organization, '/settings/workspace/locale'), [
            'locale' => 'fr',
        ])
        ->assertSessionHasErrors('locale');

    expect($owner->fresh()->locale)->toBe('en');
});
