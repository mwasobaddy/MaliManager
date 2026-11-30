<?php

use App\Actions\Leases\SplitUtilityBill;
use App\Models\Lease;
use App\Models\LeaseAdditionalCharge;
use App\Models\Person;
use App\Models\Plan;
use App\Models\User;
use App\Services\TenantService;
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

function billOrg(User $owner, int $units = 3): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Bill Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $org->properties()->create([
        'name' => 'Bill Block',
        'slug' => 'bill-block-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    $leases = [];
    for ($i = 0; $i < $units; $i++) {
        $unit = $property->units()->create(['name' => 'U'.$i, 'status' => 'occupied', 'created_by' => $owner->id]);
        $person = Person::create(['first_name' => 'Tenant'.$i, 'last_name' => 'Test', 'phone' => '+25470000000'.$i]);
        $leases[] = Lease::create([
            'person_id' => $person->id,
            'organization_id' => $org->id,
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'starts_at' => '2026-01-01',
            'rent_amount' => '10000.00',
            'rent_frequency' => 'monthly',
            'currency' => 'KES',
            'status' => 'active',
        ]);
    }

    return [$org, $property, $leases];
}

function billData(array $overrides = []): array
{
    return [
        'name' => 'Water — November',
        'mode' => 'equal',
        'total' => '6000.00',
        'currency' => 'KES',
        ...$overrides,
    ];
}

test('equal split posts one-time extras that tie to the bill total', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billOrg($owner);

    $result = app(SplitUtilityBill::class)->handle($owner, $org, $property, billData());

    expect($result['created'])->toBe(3)
        ->and($result['vacant_units'])->toBe(0)
        ->and($result['skipped_currency'])->toBe(0);

    $amounts = collect($result['per_lease'])->pluck('amount')->all();
    expect($amounts)->toBe(['2000.00', '2000.00', '2000.00']);

    $extras = LeaseAdditionalCharge::where('organization_id', $org->id)->get();
    expect($extras)->toHaveCount(3)
        ->and($extras->pluck('kind')->unique()->all())->toBe(['one_time'])
        ->and((float) $extras->sum('amount'))->toBe(6000.00);
});

test('remainder pennies land on the first leases and the total still ties', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billOrg($owner);

    $result = app(SplitUtilityBill::class)->handle($owner, $org, $property, billData(['total' => '1000.00']));

    $amounts = collect($result['per_lease'])->pluck('amount')->all();
    expect($amounts)->toBe(['333.34', '333.33', '333.33']);
});

test('vacant units bill nobody and are reported', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billOrg($owner, 2);
    $property->units()->create(['name' => 'U9', 'status' => 'vacant', 'created_by' => $owner->id]);

    $result = app(SplitUtilityBill::class)->handle($owner, $org, $property, billData(['total' => '6000.00']));

    expect($result['created'])->toBe(2)
        ->and($result['vacant_units'])->toBe(1)
        ->and(collect($result['per_lease'])->pluck('amount')->all())->toBe(['3000.00', '3000.00']);
});

test('fixed mode posts the face amount to every occupied lease', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billOrg($owner, 2);

    $result = app(SplitUtilityBill::class)->handle($owner, $org, $property, billData([
        'mode' => 'fixed',
        'amount' => '500.00',
    ]));

    expect($result['created'])->toBe(2)
        ->and(collect($result['per_lease'])->pluck('amount')->all())->toBe(['500.00', '500.00']);
});

test('foreign-currency leases are skipped and counted', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property, $leases] = billOrg($owner, 2);
    $leases[0]->update(['currency' => 'USD']);

    $result = app(SplitUtilityBill::class)->handle($owner, $org, $property, billData(['total' => '6000.00']));

    expect($result['created'])->toBe(1)
        ->and($result['skipped_currency'])->toBe(1);
});

test('empty property and zero bill are rejected', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = billOrg($owner, 0);

    expect(fn () => app(SplitUtilityBill::class)->handle($owner, $org, $property, billData()))
        ->toThrow(HttpException::class);

    [$org2, $property2] = billOrg($owner);
    expect(fn () => app(SplitUtilityBill::class)->handle($owner, $org2, $property2, billData(['total' => '0.00'])))
        ->toThrow(HttpException::class);
});
