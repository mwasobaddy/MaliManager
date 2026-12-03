<?php

use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function sharedOrganization(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Shared Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function sharedLease(Organization $organization, User $owner, User $tenant): Lease
{
    $property = $organization->properties()->create([
        'name' => 'Shared House',
        'slug' => Str::slug('Shared House').'-'.$organization->id,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    $unit = $property->units()->create([
        'name' => 'S-1',
        'status' => 'occupied',
        'rent_amount' => 12000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $person = Person::create([
        'first_name' => 'Shared',
        'last_name' => 'Tenant',
        'email' => $tenant->email,
        'phone' => '+254722000999',
        'status' => 'active',
    ]);
    $tenant->forceFill(['person_id' => $person->id])->save();

    $occupant = Occupant::create([
        'organization_id' => $organization->id,
        'person_id' => $person->id,
        'status' => 'active',
    ]);
    $occupant->units()->attach($unit->id, ['created_by' => $owner->id]);

    return Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'occupant_id' => $occupant->id,
        'rent_amount' => 12000,
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'starts_at' => now()->subMonth()->toDateString(),
        'agreement_text' => '<p>{{occupant_name}} rents {{unit_name}} at {{property_name}}.</p>',
        'status' => 'active',
    ]);
}

test('a signed receipt link opens without a login', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);

    $payment = Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '12000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $url = URL::temporarySignedRoute(
        'shared.receipts.show',
        now()->addDay(),
        ['payment' => $payment->id],
    );

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organisation/payments/receipt')
            ->where('amount', '12000.00'));
});

test('a signed agreement link renders the merged agreement', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);

    $url = URL::temporarySignedRoute(
        'shared.agreements.show',
        now()->addDay(),
        ['lease' => $lease->id],
    );

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('shared/agreement')
            ->where('agreementHtml', '<p>Shared Tenant rents S-1 at Shared House.</p>'));
});

test('expired and tampered share links are refused', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);

    $payment = Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '12000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $expired = URL::temporarySignedRoute(
        'shared.receipts.show',
        now()->subMinute(),
        ['payment' => $payment->id],
    );

    expect($this->get($expired)->status())->not->toBe(200);

    $valid = URL::temporarySignedRoute(
        'shared.receipts.show',
        now()->addDay(),
        ['payment' => $payment->id],
    );

    expect(
        $this->get(str_replace('/receipts/'.$payment->id, '/receipts/'.($payment->id + 1), $valid))->status(),
    )->not->toBe(200);
});

test('share urls are exposed on money and the tenant portal', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = sharedOrganization($owner);
    $tenant = User::factory()->create(['onboarded_at' => now()]);
    $lease = sharedLease($organization, $owner, $tenant);

    Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '12000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $domain = $organization->tenant->domains()->first()->domain;

    $this->actingAs($owner)
        ->get("http://{$domain}/payments")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('payments.0.share_url', fn ($url) => str_contains($url, '/share/receipts/')));

    $this->actingAs($tenant)
        ->get(route('searcher.rentals'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('receipts.0.share_url', fn ($url) => str_contains($url, '/share/receipts/'))
            ->where('leases.0.agreement_share_url', fn ($url) => str_contains($url, '/share/agreements/')));
});
