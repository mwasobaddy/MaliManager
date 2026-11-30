<?php

use App\Actions\Maintenance\EscalateOverdueRequests;
use App\Mail\OperationalNoticeMail;
use App\Models\MaintenanceRequest;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use App\Services\TenantService;
use App\Support\MaintenanceSla;
use Carbon\CarbonImmutable;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function slaOrg(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'SLA Estates',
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

function slaRequest(Organization $org, Property $property, ?Unit $unit, User $owner, array $overrides = []): MaintenanceRequest
{
    return MaintenanceRequest::create([
        'tenant_id' => $org->tenant_id,
        'organization_id' => $org->id,
        'property_id' => $property->id,
        'unit_id' => $unit?->id,
        'title' => 'Leaking tap',
        'description' => 'Kitchen tap leaks.',
        'status' => 'opened',
        'priority' => 'medium',
        'created_by' => $owner->id,
        ...$overrides,
    ]);
}

test('sla policy resolves house defaults and org overrides', function () {
    expect(MaintenanceSla::policyFor('urgent'))->toBe(['response_hours' => 4, 'resolve_hours' => 24]);
    expect(MaintenanceSla::policyFor('medium'))->toBe(['response_hours' => 72, 'resolve_hours' => 168]);
    expect(MaintenanceSla::policyFor('unknown-kind'))->toBe(['response_hours' => 72, 'resolve_hours' => 168]);

    $custom = ['maintenance_sla' => ['urgent' => ['response_hours' => 1, 'resolve_hours' => 8]]];
    expect(MaintenanceSla::policyFor('urgent', $custom))->toBe(['response_hours' => 1, 'resolve_hours' => 8]);
    expect(MaintenanceSla::policyFor('high', $custom))->toBe(['response_hours' => 24, 'resolve_hours' => 72]);

    $due = MaintenanceSla::resolveDueAt('high', CarbonImmutable::parse('2026-11-01 10:00:00'));
    expect($due->toDateTimeString())->toBe('2026-11-04 10:00:00');
});

test('escalator climbs one level per run and notifies exactly once per level', function () {
    Mail::fake();
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property, $unit] = slaOrg($owner);

    $request = slaRequest($org, $property, $unit, $owner, ['sla_due_at' => '2026-01-01 00:00:00']);

    $first = app(EscalateOverdueRequests::class)->handle(CarbonImmutable::parse('2026-02-01 06:00:00'));
    expect($first['escalated'])->toBe(1);
    Mail::assertSent(OperationalNoticeMail::class, 1);

    $fresh = $request->fresh();
    expect($fresh->escalation_level)->toBe(1)
        ->and($fresh->escalated_at)->not->toBeNull()
        ->and($fresh->acknowledged_at)->toBeNull();

    // A rerun climbs exactly one more level, then the cap holds: each
    // level notifies exactly once, and no run ever double-posts.
    $rerun = app(EscalateOverdueRequests::class)->handle(CarbonImmutable::parse('2026-02-01 18:00:00'));
    expect($rerun['escalated'])->toBe(1);
    expect($request->fresh()->escalation_level)->toBe(2);
    Mail::assertSent(OperationalNoticeMail::class, 2);
    expect(MaintenanceRequest::where('organization_id', $org->id)->count())->toBe(1);

    // At the cap, further runs change nothing.
    $capped = app(EscalateOverdueRequests::class)->handle(CarbonImmutable::parse('2026-02-02 06:00:00'));
    expect($capped['escalated'])->toBe(0);
    Mail::assertSent(OperationalNoticeMail::class, 2);
});

test('escalator skips resolved rows and rows still inside sla', function () {
    Mail::fake();
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property, $unit] = slaOrg($owner);

    slaRequest($org, $property, $unit, $owner, ['status' => 'resolved', 'sla_due_at' => '2026-01-01 00:00:00']);
    slaRequest($org, $property, $unit, $owner, ['sla_due_at' => '2027-01-01 00:00:00']);

    $result = app(EscalateOverdueRequests::class)->handle(CarbonImmutable::parse('2026-02-01 06:00:00'));

    expect($result['escalated'])->toBe(0);
});

test('breach scope finds overdue and unacknowledged escalations only', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property, $unit] = slaOrg($owner);

    $overdue = slaRequest($org, $property, $unit, $owner, ['sla_due_at' => '2026-01-01 00:00:00']);
    $escalated = slaRequest($org, $property, $unit, $owner, ['escalated_at' => '2026-02-01 00:00:00', 'escalation_level' => 1]);
    $acked = slaRequest($org, $property, $unit, $owner, ['escalated_at' => '2026-02-01 00:00:00', 'escalation_level' => 1, 'acknowledged_at' => '2026-02-02 00:00:00']);
    slaRequest($org, $property, $unit, $owner, ['status' => 'resolved', 'sla_due_at' => '2026-01-01 00:00:00']);
    slaRequest($org, $property, $unit, $owner, ['sla_due_at' => '2027-01-01 00:00:00']);

    $ids = MaintenanceRequest::query()->where('organization_id', $org->id)->breached()->pluck('id')->all();

    expect($ids)->toContain($overdue->id, $escalated->id)
        ->and($ids)->not->toContain($acked->id)
        ->and(count($ids))->toBe(2);
});
