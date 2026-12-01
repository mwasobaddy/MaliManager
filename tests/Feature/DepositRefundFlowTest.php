<?php

use App\Enums\DepositRefundStatus;
use App\Enums\SubPermissionKey;
use App\Models\Delegation;
use App\Models\DepositDeduction;
use App\Models\DepositRefund;
use App\Models\Inspection;
use App\Models\Lease;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Plan;
use App\Models\Property;
use App\Models\SubPermission;
use App\Models\SubRole;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function simpleFlowOrg(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Refund Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $org->properties()->create([
        'name' => 'Block A',
        'slug' => 'block-a-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'created_by' => $owner->id]);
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

    return [$org, $property, $lease];
}

function simpleRefundUrl(Organization $org, string $path): string
{
    return "http://{$org->tenant->domains()->value('domain')}{$path}";
}

function pendingSimpleRefund(Organization $org, Lease $lease, User $owner, array $overrides = []): DepositRefund
{
    return DepositRefund::create([
        'organization_id' => $org->id,
        'lease_id' => $lease->id,
        'amount_cents' => 50000_00,
        'currency' => 'KES',
        'reason' => 'End of lease',
        'status' => DepositRefundStatus::Pending,
        'requested_by' => $owner->id,
        ...$overrides,
    ]);
}

function flowManagerWith(User $org_owner_helper, Organization $org, array $keys, string $name = 'Manager'): User
{
    $role = SubRole::create([
        'organization_id' => $org->id,
        'name' => $name,
        'slug' => Str::slug($name).'-'.$org->id,
        'created_by' => $org_owner_helper->id,
    ]);
    $role->subPermissions()->attach(SubPermission::whereIn('key', $keys)->pluck('id'));

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($staff->id, ['sub_role_id' => $role->id, 'status' => 'active']);

    $membership = OrganizationUser::where('organization_id', $org->id)->where('user_id', $staff->id)->firstOrFail();
    $propertyId = $org->properties()->value('id');
    Delegation::create([
        'organization_id' => $org->id,
        'organization_user_id' => $membership->id,
        'delegatable_type' => Property::class,
        'delegatable_id' => $propertyId,
        'created_by' => $org_owner_helper->id,
    ]);

    return $staff;
}

test('simple flow toggles by org size and explicit setting', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org] = simpleFlowOrg($owner);

    // Three units: simple flow by default.
    $this->actingAs($owner)->get(simpleRefundUrl($org, '/deposit-refunds'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('formal_refund_flow', false)
            ->where('approval_threshold', null));

    $this->actingAs($owner)
        ->from(simpleRefundUrl($org, '/deposit-refunds'))
        ->put(simpleRefundUrl($org, '/deposit-refunds/settings'), [
            'approval_threshold' => '100000.00',
            'formal_refund_flow' => true,
        ])
        ->assertRedirect();

    expect($org->fresh()->depositApprovalThreshold())->toBe('100000.00');

    $this->actingAs($owner)->get(simpleRefundUrl($org, '/deposit-refunds'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('formal_refund_flow', true));
});

test('one-click settle pays small refunds and links the payment', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org] = simpleFlowOrg($owner);
    $lease = Lease::where('organization_id', $org->id)->firstOrFail();
    $refund = pendingSimpleRefund($org, $lease, $owner);

    $this->actingAs($owner)
        ->post(simpleRefundUrl($org, "/deposit-refunds/{$refund->id}/approve-and-pay"), ['reference' => 'TXB2C9'])
        ->assertRedirect();

    $refund->refresh();
    expect($refund->status)->toBe(DepositRefundStatus::Paid)
        ->and($refund->decided_by)->toBe($owner->id);

    $payout = Payment::where('deposit_refund_id', $refund->id)->firstOrFail();
    expect($payout->status)->toBe('refunded')
        ->and((float) $payout->amount)->toBe(50000.00);
});

test('one-click settle refuses over-threshold payouts without a second approver', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org] = simpleFlowOrg($owner);
    $lease = Lease::where('organization_id', $org->id)->firstOrFail();
    $org->settings = ['deposit_approval_threshold' => '10000.00'];
    $org->save();
    $refund = pendingSimpleRefund($org, $lease, $owner);

    $this->actingAs($owner)
        ->from(simpleRefundUrl($org, '/deposit-refunds'))
        ->post(simpleRefundUrl($org, "/deposit-refunds/{$refund->id}/approve-and-pay"), [])
        ->assertRedirect();
    assertErrorToast();
    expect($refund->fresh()->status)->toBe(DepositRefundStatus::Pending);
});

test('approve-key manager releases over-threshold refunds second', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org] = simpleFlowOrg($owner);
    $lease = Lease::where('organization_id', $org->id)->firstOrFail();
    $org->settings = ['deposit_approval_threshold' => '10000.00'];
    $org->save();

    $manager = flowManagerWith($owner, $org, [SubPermissionKey::DepositApprove->value]);
    $refund = pendingSimpleRefund($org, $lease, $owner);

    // Manager banks the first approval; the refund stays pending.
    $this->actingAs($manager)
        ->patch(simpleRefundUrl($org, "/deposit-refunds/{$refund->id}"), ['decision' => 'approve'])
        ->assertRedirect();
    expect($refund->fresh()->status)->toBe(DepositRefundStatus::Pending);

    // A manager cannot one-click pay or decide twice; the owner releases it.
    $this->actingAs($manager)
        ->from(simpleRefundUrl($org, '/deposit-refunds'))
        ->post(simpleRefundUrl($org, "/deposit-refunds/{$refund->id}/approve-and-pay"), [])
        ->assertRedirect();
    assertErrorToast();

    $this->actingAs($owner)
        ->patch(simpleRefundUrl($org, "/deposit-refunds/{$refund->id}"), ['decision' => 'approve', 'note' => 'OK'])
        ->assertRedirect();
    expect($refund->fresh()->status)->toBe(DepositRefundStatus::Approved);
});

test('inspection summary builds an inspection from deduction photos', function () {
    Storage::fake('public');
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = simpleFlowOrg($owner);
    $lease = Lease::where('organization_id', $org->id)->firstOrFail();
    $refund = pendingSimpleRefund($org, $lease, $owner);

    $deduction = DepositDeduction::create([
        'organization_id' => $org->id,
        'refund_id' => $refund->id,
        'description' => 'Broken window',
        'amount_cents' => 2000_00,
        'created_by' => $owner->id,
    ]);
    $deduction->addMedia(UploadedFile::fake()->image('damage.jpg'))->toMediaCollection('photos');

    $this->actingAs($owner)
        ->post(simpleRefundUrl($org, "/deposit-refunds/{$refund->id}/inspection-summary"))
        ->assertRedirect();

    $refund->refresh();
    expect($refund->inspection_id)->not->toBeNull();

    $inspection = Inspection::find($refund->inspection_id);
    expect($inspection)->not->toBeNull()
        ->and($inspection->property_id)->toBe($property->id)
        ->and($inspection->getMedia('photos'))->toHaveCount(1);
});

test('simple-flow pending refunds accept photo deductions, formal pending refunds stay locked', function () {
    Storage::fake('public');
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org] = simpleFlowOrg($owner);
    $lease = Lease::where('organization_id', $org->id)->firstOrFail();
    $refund = pendingSimpleRefund($org, $lease, $owner);

    // Simple org (no explicit formal flag): pending edits inline.
    $this->actingAs($owner)
        ->post(simpleRefundUrl($org, "/deposit-refunds/{$refund->id}/deductions"), [
            'description' => 'Scuffed paint',
            'amount' => '1500.00',
            'photos' => [UploadedFile::fake()->image('scuff.jpg')],
        ])
        ->assertRedirect();
    expect($refund->deductions()->count())->toBe(1);

    // Formal org: a pending refund is post-review, so the list is locked.
    $org->settings = ['formal_refund_flow' => true];
    $org->save();

    $this->actingAs($owner)
        ->from(simpleRefundUrl($org, '/deposit-refunds'))
        ->post(simpleRefundUrl($org, "/deposit-refunds/{$refund->id}/deductions"), [
            'description' => 'Extra chip',
            'amount' => '500.00',
            'photos' => [UploadedFile::fake()->image('chip.jpg')],
        ])
        ->assertRedirect();
    assertErrorToast();
    expect($refund->deductions()->count())->toBe(1);
});
