<?php

use App\Actions\Payments\CreatePayment;
use App\Actions\Payments\DeletePayment;
use App\Actions\Payments\UpdatePayment;
use App\Actions\Statements\CloseStatementPeriod;
use App\Actions\Statements\ReopenStatementPeriod;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OwnerStatementSnapshot;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\StatementPeriod;
use App\Models\StatementSnapshot;
use App\Models\User;
use App\Services\OwnerStatementService;
use App\Services\RentArrearsService;
use App\Services\TenantService;
use App\Services\TenantStatementService;
use Carbon\CarbonImmutable;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function periodOrganization(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Period Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function periodUrl(Organization $organization, string $path): string
{
    return 'http://'.$organization->tenant->domains()->value('domain').$path;
}

/**
 * @return array{0: Property, 1: Lease}
 */
function periodLease(Organization $organization, User $owner): array
{
    $property = $organization->properties()->create([
        'name' => 'Period House',
        'slug' => Str::slug('Period House').'-'.$organization->id,
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    $unit = $property->units()->create([
        'name' => 'P-1',
        'status' => 'occupied',
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'created_by' => $owner->id,
    ]);

    $person = Person::create([
        'first_name' => 'Period',
        'last_name' => 'Tenant',
        'status' => 'active',
    ]);

    $occupant = Occupant::create([
        'organization_id' => $organization->id,
        'person_id' => $person->id,
        'status' => 'active',
    ]);
    $occupant->units()->attach($unit->id, ['created_by' => $owner->id]);

    $lease = Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'occupant_id' => $occupant->id,
        'rent_amount' => 10000,
        'rent_frequency' => 'monthly',
        'rent_due_day' => 1,
        'currency' => 'KES',
        'starts_at' => '2026-01-01',
        'status' => 'active',
    ]);

    return [$property, $lease];
}

function periodPayment(User $actor, Organization $organization, Lease $lease, string $amount, string $paidOn, string $type = 'rent'): Payment
{
    return app(CreatePayment::class)->handle($actor, $organization->id, [
        'lease_id' => $lease->id,
        'amount' => $amount,
        'currency' => 'KES',
        'paid_on' => $paidOn,
        'method' => 'cash',
        'status' => 'received',
        'type' => $type,
    ]);
}

test('closing a month snapshots the statement and freezes later edits', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [, $lease] = periodLease($organization, $owner);

    periodPayment($owner, $organization, $lease, '4000.00', '2026-01-10');

    $result = app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    expect($result['snapshots'])->toBe(1)
        ->and($result['period']->status)->toBe(StatementPeriod::STATUS_CLOSED)
        ->and(StatementSnapshot::query()->count())->toBe(1);

    $snapshot = StatementSnapshot::query()->firstOrFail();
    expect($snapshot->outstanding)->toBe('6000.00')
        ->and($snapshot->payload['paid_total'])->toBe('4000.00');

    // A row written straight to the database (bypassing the guard) must not
    // change the frozen statement.
    Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '1000.00',
        'currency' => 'KES',
        'paid_on' => '2026-01-20',
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $statement = app(TenantStatementService::class)->forLease($lease->fresh(), 2026, 1);

    expect($statement['frozen'])->toBeTrue()
        ->and($statement['paid_total'])->toBe('4000.00')
        ->and($statement['closing_balance'])->toBe('6000.00');
});

test('the next month opens from the closed snapshot', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [, $lease] = periodLease($organization, $owner);

    periodPayment($owner, $organization, $lease, '4000.00', '2026-01-10');
    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    periodPayment($owner, $organization, $lease, '2000.00', '2026-02-10');

    $february = app(TenantStatementService::class)->forLease($lease->fresh(), 2026, 2);

    expect($february['opening_balance'])->toBe('6000.00')
        ->and($february['opening_frozen'])->toBeTrue()
        ->and($february['paid_total'])->toBe('2000.00')
        ->and($february['closing_balance'])->toBe('14000.00');
});

test('payments cannot be created in a closed month', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [, $lease] = periodLease($organization, $owner);

    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);
    $count = Payment::query()->count();

    $this->actingAs($owner)
        ->post(periodUrl($organization, '/payments'), [
            'lease_id' => $lease->id,
            'amount' => '1500.00',
            'currency' => 'KES',
            'paid_on' => '2026-01-15',
            'method' => 'cash',
            'status' => 'received',
            'type' => 'rent',
        ])
        ->assertRedirect();

    assertErrorToast();
    expect(Payment::query()->count())->toBe($count);
});

test('payments cannot be edited or deleted in a closed month', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [, $lease] = periodLease($organization, $owner);

    $payment = periodPayment($owner, $organization, $lease, '4000.00', '2026-01-10');
    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    expect(fn () => app(UpdatePayment::class)->handle($payment, [
        'lease_id' => $lease->id,
        'amount' => '3000.00',
        'currency' => 'KES',
        'paid_on' => '2026-01-10',
        'method' => 'cash',
        'status' => 'received',
    ]))->toThrow(HttpException::class)
        ->and(fn () => app(DeletePayment::class)->handle($payment))
        ->toThrow(HttpException::class);
});

test('reopening clears the snapshot and unlocks the month', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [, $lease] = periodLease($organization, $owner);

    periodPayment($owner, $organization, $lease, '4000.00', '2026-01-10');
    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    $period = app(ReopenStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    expect($period->status)->toBe(StatementPeriod::STATUS_REOPENED)
        ->and(StatementSnapshot::query()->count())->toBe(0);

    periodPayment($owner, $organization, $lease, '1000.00', '2026-01-15');

    $statement = app(TenantStatementService::class)->forLease($lease->fresh(), 2026, 1);

    expect($statement['frozen'])->toBeFalse()
        ->and($statement['paid_total'])->toBe('5000.00')
        ->and($statement['closing_balance'])->toBe('5000.00');
});

test('closing out of order and the current month are refused', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    periodLease($organization, $owner);

    expect(fn () => app(CloseStatementPeriod::class)->handle($owner, $organization, (int) now()->year, (int) now()->month))
        ->toThrow(HttpException::class);

    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 2);

    expect(fn () => app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1))
        ->toThrow(HttpException::class);

    expect(fn () => app(ReopenStatementPeriod::class)->handle($owner, $organization, 2026, 1))
        ->toThrow(HttpException::class);

    $period = app(ReopenStatementPeriod::class)->handle($owner, $organization, 2026, 2);

    expect($period->status)->toBe(StatementPeriod::STATUS_REOPENED);
});

test('a closed owner statement keeps the frozen lease figures', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [$property, $lease] = periodLease($organization, $owner);

    periodPayment($owner, $organization, $lease, '10000.00', '2026-01-10');
    periodPayment($owner, $organization, $lease, '1500.00', '2026-01-12', 'utility');

    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);
    // A backdated row written past the guard must not move the frozen
    // owner statement.
    Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '5000.00',
        'currency' => 'KES',
        'paid_on' => '2026-01-20',
        'method' => 'cash',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $statement = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 1);

    expect($statement['frozen'])->toBeTrue()
        ->and($statement['sections'][0]['rent_collected'])->toBe('10000.00')
        ->and($statement['sections'][0]['utility_collected'])->toBe('1500.00')
        ->and($statement['sections'][0]['collected'])->toBe('11500.00')
        ->and($statement['sections'][0]['outstanding'])->toBe('0.00')
        ->and($statement['sections'][0]['tenants'][0]['rent_due'])->toBe('10000.00')
        ->and($statement['sections'][0]['tenants'][0]['paid'])->toBe('11500.00');
});

test('balances and ageing keep the closed expected total after a rent edit', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [, $lease] = periodLease($organization, $owner);

    periodPayment($owner, $organization, $lease, '4000.00', '2026-01-10');
    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    // A later rent change must not reprice the frozen January.
    $lease->forceFill(['rent_amount' => 20000])->save();
    $lease = $lease->fresh();

    $this->travelTo(CarbonImmutable::create(2026, 2, 28, 12));

    $february = app(RentArrearsService::class)
        ->balanceAt($lease, CarbonImmutable::create(2026, 2, 28)->endOfDay());

    expect($february['expected'])->toBe('30000.00')
        ->and($february['paid'])->toBe('4000.00')
        ->and($february['outstanding'])->toBe('26000.00');

    $ageing = app(RentArrearsService::class)->ageingFor($organization);

    $outstanding = (float) $ageing['current']['outstanding']
        + (float) $ageing['30']['outstanding']
        + (float) $ageing['60']['outstanding']
        + (float) $ageing['90+']['outstanding'];

    expect($outstanding)->toBe(26000.0);
});

test('an owner can close a range of months and already closed months are skipped', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    periodLease($organization, $owner);

    $this->actingAs($owner)
        ->post(periodUrl($organization, '/statements/period/close-range'), [
            'from_year' => 2026,
            'from_month' => 1,
            'to_year' => 2026,
            'to_month' => 2,
        ])
        ->assertRedirect();

    expect(StatementPeriod::query()->where('status', StatementPeriod::STATUS_CLOSED)->count())->toBe(2)
        ->and(StatementSnapshot::query()->count())->toBe(2);

    $again = app(CloseStatementPeriod::class)
        ->handleRange($owner, $organization, 2026, 1, 2026, 2);

    expect($again['months'])->toBe(0)
        ->and($again['snapshots'])->toBe(0)
        ->and($again['skipped'])->toBe(['January 2026', 'February 2026']);
});

test('owner statement expenses are frozen at close', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [$property, $lease] = periodLease($organization, $owner);

    periodPayment($owner, $organization, $lease, '10000.00', '2026-01-10');

    Expense::create([
        'organization_id' => $organization->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $property->id,
        'category' => 'maintenance',
        'amount' => '2000.00',
        'currency' => 'KES',
        'spent_on' => '2026-01-20',
        'status' => 'paid',
        'created_by' => $owner->id,
    ]);

    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 1);

    // An expense added after close must not move the frozen owner statement.
    Expense::create([
        'organization_id' => $organization->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $property->id,
        'category' => 'maintenance',
        'amount' => '5000.00',
        'currency' => 'KES',
        'spent_on' => '2026-01-25',
        'status' => 'paid',
        'created_by' => $owner->id,
    ]);

    $statement = app(OwnerStatementService::class)
        ->forProperty($organization, $property->fresh(), 2026, 1);

    expect($statement['frozen'])->toBeTrue()
        ->and($statement['sections'][0]['expenses'])->toBe('2000.00')
        ->and($statement['sections'][0]['net'])->toBe('8000.00')
        ->and(OwnerStatementSnapshot::query()->count())->toBe(1);
});

test('the close preview is server-side and warns about open or pending months', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    [, $lease] = periodLease($organization, $owner);

    Payment::create([
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'lease_id' => $lease->id,
        'occupant_id' => $lease->occupant_id,
        'amount' => '1500.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'pending',
        'type' => 'rent',
    ]);

    $this->actingAs($owner)
        ->get(periodUrl($organization, '/statements?year='.now()->year.'&month='.now()->month))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('close_preview.tenants', 1)
            ->where('close_preview.warnings', fn ($warnings) => collect($warnings)->contains('This month has not ended yet.')
                && collect($warnings)->contains('1 pending payment is not counted.')));
});

test('a range close aborts atomically when a later month is already closed', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = periodOrganization($owner);
    periodLease($organization, $owner);

    app(CloseStatementPeriod::class)->handle($owner, $organization, 2026, 2);

    expect(fn () => app(CloseStatementPeriod::class)
        ->handleRange($owner, $organization, 2026, 1, 2026, 2))
        ->toThrow(HttpException::class);

    expect(StatementPeriod::query()
        ->where('organization_id', $organization->id)
        ->where('year', 2026)
        ->where('month', 1)
        ->where('status', StatementPeriod::STATUS_CLOSED)
        ->exists())->toBeFalse();
});
