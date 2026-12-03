<?php

use App\Models\CashHandover;
use App\Models\Lease;
use App\Models\Notification;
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
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function offlineOrganization(User $owner, string $name = 'Offline Rentals'): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: $name,
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function offlineUrl(Organization $organization, string $path): string
{
    $domain = $organization->tenant->domains()->first()->domain;

    return "http://{$domain}{$path}";
}

function offlineLease(Organization $organization, User $owner, string $unitName = 'O-1'): Lease
{
    $property = $organization->properties()->create([
        'name' => 'Offline House',
        'slug' => Str::slug('Offline House').'-'.$organization->id,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    $unit = $property->units()->create([
        'name' => $unitName,
        'status' => 'occupied',
        'rent_amount' => 15000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $person = Person::create([
        'first_name' => 'Offline',
        'last_name' => 'Tenant',
        'phone' => '+254700000111',
        'status' => 'active',
    ]);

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
        'rent_amount' => 15000,
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'starts_at' => now()->subMonth()->toDateString(),
        'status' => 'active',
    ]);
}

function offlinePayload(Lease $lease, string $uuid, ?string $offlineAt = null): array
{
    return [
        'client_uuid' => $uuid,
        'lease_id' => $lease->id,
        'amount' => '15000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'period_start' => now()->startOfMonth()->toDateString(),
        'period_end' => now()->endOfMonth()->toDateString(),
        'method' => 'cash',
        'reference' => 'CASH-1',
        'status' => 'received',
        'notes' => 'Recorded offline.',
        'recorded_offline_at' => $offlineAt,
    ];
}

test('a replayed client uuid resolves to the same payment', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = offlineOrganization($owner);
    $lease = offlineLease($organization, $owner);
    $payload = offlinePayload($lease, '550e8400-e29b-41d4-a716-446655440000');

    $first = $this->actingAs($owner)
        ->postJson(offlineUrl($organization, '/payments'), $payload)
        ->assertCreated()
        ->json('payment_id');

    $second = $this->actingAs($owner)
        ->postJson(offlineUrl($organization, '/payments'), $payload)
        ->assertOk()
        ->json('payment_id');

    expect($second)->toBe($first)
        ->and(Payment::count())->toBe(1);
});

test('an offline payment stores the offline timestamp and shows it on money', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = offlineOrganization($owner);
    $lease = offlineLease($organization, $owner);
    $offlineAt = now()->subHours(2)->toDateTimeString();

    $this->actingAs($owner)
        ->postJson(
            offlineUrl($organization, '/payments'),
            offlinePayload($lease, '550e8400-e29b-41d4-a716-446655440001', $offlineAt),
        )
        ->assertCreated();

    $payment = Payment::firstOrFail();

    expect($payment->recorded_offline_at)->not->toBeNull()
        ->and($payment->recorded_offline_at->toDateTimeString())->toBe($offlineAt);

    $this->actingAs($owner)
        ->get(offlineUrl($organization, '/payments'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/money')
            ->where('payments.0.id', $payment->id)
            ->where('payments.0.recorded_offline_at', fn ($value) => $value !== null)
            ->where('payments.0.synced_at', fn ($value) => $value !== null));
});

test('the same uuid in another organization creates its own payment', function () {
    $firstOwner = User::factory()->create(['onboarded_at' => now()]);
    $firstOrganization = offlineOrganization($firstOwner, 'First Offline');
    $firstLease = offlineLease($firstOrganization, $firstOwner);

    $secondOwner = User::factory()->create(['onboarded_at' => now()]);
    $secondOrganization = offlineOrganization($secondOwner, 'Second Offline');
    $secondLease = offlineLease($secondOrganization, $secondOwner);

    $uuid = '550e8400-e29b-41d4-a716-446655440002';

    $this->actingAs($firstOwner)
        ->postJson(offlineUrl($firstOrganization, '/payments'), offlinePayload($firstLease, $uuid))
        ->assertCreated();

    $this->actingAs($secondOwner)
        ->postJson(offlineUrl($secondOrganization, '/payments'), offlinePayload($secondLease, $uuid))
        ->assertCreated();

    expect(Payment::count())->toBe(2);
});

test('a malformed client uuid is rejected', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = offlineOrganization($owner);
    $lease = offlineLease($organization, $owner);

    $this->actingAs($owner)
        ->postJson(offlineUrl($organization, '/payments'), offlinePayload($lease, 'not-a-uuid'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('client_uuid');
});

test('a handover includes cash waiting in the offline queue', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = offlineOrganization($owner);
    offlineLease($organization, $owner);

    $this->actingAs($owner)
        ->post(offlineUrl($organization, '/handovers'), [
            'counted_total' => '5000',
            'offline_cash_total' => '5000',
            'offline_recorded_total' => '8000',
            'offline_payment_count' => 2,
        ])
        ->assertRedirect();

    $handover = CashHandover::query()->firstOrFail();

    expect($handover->expected_total)->toBe('5000.00')
        ->and($handover->recorded_total)->toBe('8000.00')
        ->and($handover->payment_count)->toBe(2)
        ->and($handover->offline_cash_total)->toBe('5000.00')
        ->and($handover->offline_recorded_total)->toBe('8000.00')
        ->and($handover->offline_payment_count)->toBe(2)
        ->and($handover->discrepancy)->toBe('0.00');
});

test('a late offline payment tells the owners it synced', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = offlineOrganization($owner);
    $lease = offlineLease($organization, $owner);

    $this->actingAs($owner)
        ->postJson(
            offlineUrl($organization, '/payments'),
            offlinePayload(
                $lease,
                '550e8400-e29b-41d4-a716-446655440003',
                now()->subHours(3)->toDateTimeString(),
            ),
        )
        ->assertCreated();

    $notice = Notification::query()
        ->where('user_id', $owner->id)
        ->where('event', 'operational_notice')
        ->firstOrFail();

    expect($notice->subject)->toContain('Offline payment synced')
        ->and($notice->body)->toContain('offline at');
});

test('a late queued payment moves out of the handover offline bucket', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = offlineOrganization($owner);
    $lease = offlineLease($organization, $owner);
    $uuid = '550e8400-e29b-41d4-a716-446655440004';

    $this->actingAs($owner)
        ->post(offlineUrl($organization, '/handovers'), [
            'counted_total' => '15000',
            'offline_cash_total' => '15000',
            'offline_recorded_total' => '15000',
            'offline_payment_count' => 1,
            'offline_client_uuids' => [$uuid],
        ])
        ->assertRedirect();

    $handover = CashHandover::query()->firstOrFail();

    $this->actingAs($owner)
        ->postJson(
            offlineUrl($organization, '/payments'),
            offlinePayload($lease, $uuid, now()->subHour()->toDateTimeString()),
        )
        ->assertCreated();

    $handover->refresh();

    expect($handover->expected_total)->toBe('15000.00')
        ->and($handover->offline_cash_total)->toBe('0.00')
        ->and($handover->offline_recorded_total)->toBe('0.00')
        ->and($handover->offline_payment_count)->toBe(0)
        ->and($handover->offline_client_uuids)->toBe([]);
});

test('a payment not listed in the handover leaves it untouched', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = offlineOrganization($owner);
    $lease = offlineLease($organization, $owner);

    $this->actingAs($owner)
        ->post(offlineUrl($organization, '/handovers'), [
            'counted_total' => '15000',
            'offline_cash_total' => '15000',
            'offline_recorded_total' => '15000',
            'offline_payment_count' => 1,
            'offline_client_uuids' => ['550e8400-e29b-41d4-a716-446655440005'],
        ])
        ->assertRedirect();

    $this->actingAs($owner)
        ->postJson(
            offlineUrl($organization, '/payments'),
            offlinePayload(
                $lease,
                '550e8400-e29b-41d4-a716-446655440006',
                now()->subHour()->toDateTimeString(),
            ),
        )
        ->assertCreated();

    $handover = CashHandover::query()->firstOrFail();

    expect($handover->offline_cash_total)->toBe('15000.00')
        ->and($handover->offline_payment_count)->toBe(1);
});

test('late-sync and handover notices use the owner language', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now(), 'locale' => 'sw']);
    $organization = offlineOrganization($owner);
    $lease = offlineLease($organization, $owner);

    $this->actingAs($owner)
        ->postJson(
            offlineUrl($organization, '/payments'),
            offlinePayload(
                $lease,
                '550e8400-e29b-41d4-a716-446655440007',
                now()->subHour()->toDateTimeString(),
            ),
        )
        ->assertCreated();

    $this->actingAs($owner)
        ->post(offlineUrl($organization, '/handovers'), [
            'counted_total' => '0',
        ])
        ->assertRedirect();

    expect(Notification::query()
        ->where('user_id', $owner->id)
        ->where('subject', 'like', 'Malipo ya nje ya mtandao%')
        ->exists())->toBeTrue()
        ->and(Notification::query()
            ->where('user_id', $owner->id)
            ->where('subject', 'like', 'Makabidhiano ya taslimu%')
            ->exists())->toBeTrue();
});
