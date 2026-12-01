<?php

use App\Models\Lease;
use App\Models\Person;
use App\Models\Plan;
use App\Models\User;
use App\Services\Reporting\ReportService;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

test('heavy report datasets are cached per org and range', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Cache Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $organization->properties()->create([
        'name' => 'Block A', 'slug' => 'block-a', 'status' => 'active', 'created_by' => $owner->id,
    ]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'created_by' => $owner->id]);
    $person = Person::create(['first_name' => 'Cache', 'last_name' => 'Test']);
    $lease = Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'starts_at' => '2026-01-01',
        'rent_amount' => '10000.00',
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'status' => 'active',
    ]);

    $service = new ReportService($organization->id);
    $first = $service->build('arrears_ageing', null, null);

    expect($first['rows'])->not->toBeEmpty();

    // A new overdue lease lands, but the cached read stays put.
    $unit2 = $property->units()->create(['name' => 'A2', 'status' => 'occupied', 'created_by' => $owner->id]);
    Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit2->id,
        'starts_at' => '2025-01-01',
        'rent_amount' => '5000.00',
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'status' => 'active',
    ]);

    expect($service->build('arrears_ageing', null, null))->toBe($first);

    Cache::flush();

    $fresh = $service->build('arrears_ageing', null, null);

    expect($fresh)->not->toBe($first);
    expect(collect($fresh['rows'])->sum('leases'))->toBeGreaterThan(collect($first['rows'])->sum('leases'));
});

test('queue watch fails past its thresholds', function () {
    $this->artisan('queue:watch')->assertSuccessful();

    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'probe']),
        'exception' => 'probe failure',
        'failed_at' => now()->toDateTimeString(),
    ]);

    $this->artisan('queue:watch', ['--failed-max' => 0])->assertFailed();
});
