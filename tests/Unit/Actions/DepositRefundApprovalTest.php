<?php

use App\Actions\Deposits\ApproveAndPayRefund;
use App\Actions\Deposits\DecideDepositRefund;
use App\Data\Deposits\DecideDepositRefundData;
use App\Data\Deposits\MarkDepositRefundPaidData;
use App\Enums\DepositRefundStatus;
use App\Models\DepositRefund;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\Person;
use App\Models\Plan;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function refundOrg(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Refund Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $org->properties()->create([
        'name' => 'Block A',
        'slug' => 'block-a',
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'vacant', 'created_by' => $owner->id]);
    $person = Person::create(['first_name' => 'Tenant', 'last_name' => 'Test']);
    $lease = Lease::create([
        'person_id' => $person->id,
        'organization_id' => $org->id,
        'property_id' => $property->id,
        'unit_id' => $unit->id,
        'starts_at' => '2026-01-01',
        'rent_amount' => '10000.00',
        'rent_frequency' => 'monthly',
        'currency' => 'KES',
        'deposit' => 50000,
        'status' => 'active',
    ]);

    return [$org, $lease];
}

function pendingRefund(Organization $org, Lease $lease, User $owner, array $overrides = []): DepositRefund
{
    return DepositRefund::create([
        'organization_id' => $org->id,
        'lease_id' => $lease->id,
        'amount_cents' => 60000_00,
        'currency' => 'KES',
        'reason' => 'End of lease',
        'status' => DepositRefundStatus::Pending,
        'requested_by' => $owner->id,
        ...$overrides,
    ]);
}

test('small refunds still approve in one step', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $lease] = refundOrg($owner);
    $refund = pendingRefund($org, $lease, $owner);

    $decided = app(DecideDepositRefund::class)->handle($refund, $owner, new DecideDepositRefundData(approve: true));

    expect($decided->status)->toBe(DepositRefundStatus::Approved)
        ->and($decided->decided_by)->toBe($owner->id);
});

test('big payouts bank the first approval and need a different second approver', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $lease] = refundOrg($owner);
    $org->settings = ['deposit_approval_threshold' => '50000.00'];
    $org->save();

    $manager = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($manager->id, ['is_owner' => false, 'status' => 'active']);

    $refund = pendingRefund($org, $lease, $owner);

    $banked = app(DecideDepositRefund::class)->handle($refund, $owner, new DecideDepositRefundData(approve: true));
    expect($banked->status)->toBe(DepositRefundStatus::Pending)
        ->and($banked->approved_by)->toBe($owner->id);

    // Same person cannot release their own banked approval.
    expect(fn () => app(DecideDepositRefund::class)->handle($banked->fresh(), $owner, new DecideDepositRefundData(approve: true)))
        ->toThrow(HttpException::class);

    $released = app(DecideDepositRefund::class)->handle($banked->fresh(), $manager, new DecideDepositRefundData(approve: true, note: 'Verified.'));
    expect($released->status)->toBe(DepositRefundStatus::Approved)
        ->and($released->decided_by)->toBe($manager->id);
});

test('approve-and-pay settles small refunds and refuses big ones', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $lease] = refundOrg($owner);

    $small = pendingRefund($org, $lease, $owner, ['amount_cents' => 20000_00]);
    $done = app(ApproveAndPayRefund::class)->handle($small, $owner, new MarkDepositRefundPaidData(reference: 'TXB2C1'));
    expect($done->status)->toBe(DepositRefundStatus::Paid);

    $org->settings = ['deposit_approval_threshold' => '50000.00'];
    $org->save();
    $big = pendingRefund($org, $lease, $owner);

    expect(fn () => app(ApproveAndPayRefund::class)->handle($big, $owner, new MarkDepositRefundPaidData(reference: 'TXB2C2')))
        ->toThrow(HttpException::class);
    expect($big->fresh()->status)->toBe(DepositRefundStatus::Pending);
});
