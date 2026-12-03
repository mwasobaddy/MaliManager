<?php

use App\Models\CashHandover;
use App\Models\Delegation;
use App\Models\Lease;
use App\Models\Notification;
use App\Models\Occupant;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\User;
use App\Services\TenantService;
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

function todayOrganization(User $owner): Organization
{
    $organization = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Caretaker Rentals',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );

    $organization->settings = array_merge($organization->settings ?? [], [
        'mode' => 'simple',
        'currency' => 'KES',
    ]);
    $organization->save();

    return $organization;
}

function todayUrl(Organization $organization, string $path): string
{
    $domain = $organization->tenant->domains()->first()->domain;

    return "http://{$domain}{$path}";
}

function todayProperty(Organization $organization, User $owner, string $name): Property
{
    return $organization->properties()->create([
        'name' => $name,
        'slug' => Str::slug($name),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
}

function todayLease(Organization $organization, Property $property, string $unitName, float $rent, string $firstName): array
{
    $unit = $property->units()->create([
        'name' => $unitName,
        'status' => 'occupied',
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'created_by' => $property->created_by,
    ]);

    $person = Person::create([
        'first_name' => $firstName,
        'last_name' => 'Otieno',
        'phone' => '+254722000003',
        'status' => 'active',
    ]);

    $occupant = Occupant::create([
        'organization_id' => $organization->id,
        'person_id' => $person->id,
        'status' => 'active',
        'created_by' => $property->created_by,
    ]);

    $occupant->units()->attach($unit->id, ['created_by' => $property->created_by]);

    $lease = Lease::create([
        'person_id' => $person->id,
        'organization_id' => $organization->id,
        'tenant_id' => $organization->tenant_id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'occupant_id' => $occupant->id,
        'rent_amount' => $rent,
        'rent_frequency' => 'monthly',
        'starts_at' => now()->subMonth(),
        'status' => 'active',
        'currency' => 'KES',
    ]);

    return [$unit, $lease, $occupant];
}

function todayCaretaker(Organization $organization, Property $property, User $owner): User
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

test('today scopes collection and collections to the caretaker own houses', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = todayOrganization($owner);
    $mine = todayProperty($organization, $owner, 'Mine House');
    $theirs = todayProperty($organization, $owner, 'Other House');

    [, $myLease] = todayLease($organization, $mine, 'M-1', 20000, 'Amina');
    todayLease($organization, $theirs, 'O-1', 25000, 'Brian');

    $caretaker = todayCaretaker($organization, $mine, $owner);

    $this->actingAs($caretaker)->post(todayUrl($organization, '/payments'), [
        'lease_id' => $myLease->id,
        'amount' => '20000',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
    ])->assertRedirect();

    $this->actingAs($caretaker)
        ->get(todayUrl($organization, '/overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/today')
            ->where('collection_count', 1)
            ->where('collection.0.property_name', 'Mine House')
            ->where('summary.cash', '20000.00')
            ->where('summary.recorded', '20000.00')
            ->where('summary.count', 1)
            ->has('payments', 1)
            ->where('payments.0.property_name', 'Mine House'));
});

test('a caretaker closes the day and the owner is notified of the gap', function () {
    Mail::fake();

    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = todayOrganization($owner);
    $property = todayProperty($organization, $owner, 'Mine House');
    [, $lease] = todayLease($organization, $property, 'M-1', 12000, 'Amina');

    $caretaker = todayCaretaker($organization, $property, $owner);

    $this->actingAs($caretaker)->post(todayUrl($organization, '/payments'), [
        'lease_id' => $lease->id,
        'amount' => '12000',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'cash',
        'status' => 'received',
    ])->assertRedirect();

    $this->actingAs($caretaker)
        ->post(todayUrl($organization, '/handovers'), [
            'counted_total' => '11800',
            'note' => 'Tenant paid part in coins.',
        ])
        ->assertRedirect(todayUrl($organization, '/overview'));

    $handover = CashHandover::query()->firstOrFail();

    expect($handover->expected_total)->toBe('12000.00')
        ->and($handover->recorded_total)->toBe('12000.00')
        ->and($handover->counted_total)->toBe('11800.00')
        ->and($handover->discrepancy)->toBe('-200.00')
        ->and($handover->payment_count)->toBe(1)
        ->and($handover->isAcknowledged())->toBeFalse();

    $notice = Notification::query()
        ->where('user_id', $owner->id)
        ->where('event', 'operational_notice')
        ->firstOrFail();

    expect($notice->body)->toContain('short by 200.00 KES')
        ->and($notice->body)->toContain('Tenant paid part in coins.');
});

test('the owner sees the handover on money and can acknowledge it', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = todayOrganization($owner);
    $property = todayProperty($organization, $owner, 'Mine House');
    $caretaker = todayCaretaker($organization, $property, $owner);

    $handover = CashHandover::create([
        'organization_id' => $organization->id,
        'user_id' => $caretaker->id,
        'handover_date' => now()->toDateString(),
        'expected_total' => '12000.00',
        'recorded_total' => '12000.00',
        'counted_total' => '12000.00',
        'discrepancy' => '0.00',
        'payment_count' => 1,
        'status' => CashHandover::STATUS_SUBMITTED,
    ]);

    $this->actingAs($owner)
        ->get(todayUrl($organization, '/payments'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('simple/money')
            ->where('can_acknowledge_handovers', true)
            ->has('handovers', 1)
            ->where('handovers.0.caretaker', $caretaker->name)
            ->where('handovers.0.acknowledged', false));

    $this->actingAs($owner)
        ->post(todayUrl($organization, '/handovers/'.$handover->id.'/acknowledge'))
        ->assertRedirect();

    $handover->refresh();

    expect($handover->isAcknowledged())->toBeTrue()
        ->and($handover->acknowledged_by)->toBe($owner->id)
        ->and($handover->status)->toBe(CashHandover::STATUS_ACKNOWLEDGED);
});

test('a caretaker cannot open the owner money page or payment settings', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = todayOrganization($owner);
    $property = todayProperty($organization, $owner, 'Mine House');
    $caretaker = todayCaretaker($organization, $property, $owner);

    $this->actingAs($caretaker)
        ->get(todayUrl($organization, '/payments'))
        ->assertRedirect();
    assertErrorToast();

    $this->actingAs($caretaker)
        ->get(todayUrl($organization, '/payments/setup'))
        ->assertRedirect();
    assertErrorToast();
});

test('an unassigned unit never appears on a caretaker today', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $organization = todayOrganization($owner);
    $property = todayProperty($organization, $owner, 'Mine House');
    todayLease($organization, $property, 'M-1', 20000, 'Amina');

    $caretaker = todayCaretaker($organization, $property, $owner);

    $payment = Payment::create([
        'organization_id' => $organization->id,
        'lease_id' => null,
        'amount' => '5000.00',
        'currency' => 'KES',
        'paid_on' => now()->toDateString(),
        'method' => 'mpesa',
        'status' => 'pending',
        'type' => 'rent',
        'mpesa_receipt' => 'RCP123',
    ]);

    $this->actingAs($caretaker)
        ->get(todayUrl($organization, '/overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.count', 0)
            ->where('payments', []));

    expect($payment->status)->toBe('pending');
});
