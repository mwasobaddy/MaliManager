<?php

use App\Enums\SubPermissionKey;
use App\Models\Delegation;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Plan;
use App\Models\Property;
use App\Models\SubPermission;
use App\Models\SubRole;
use App\Models\User;
use App\Services\ExpenseService;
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

function expenseFlowOrg(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Approval Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $org->properties()->create([
        'name' => 'Block A',
        'slug' => 'block-a-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    return [$org, $property];
}

function expenseFlowUrl(Organization $org, string $path): string
{
    return "http://{$org->tenant->domains()->value('domain')}{$path}";
}

function expenseFlowPayload(Property $property, array $overrides = []): array
{
    return [
        'expenseable_type' => 'property',
        'expenseable_id' => $property->id,
        'category' => 'maintenance',
        'amount' => '5000.00',
        'currency' => 'KES',
        'spent_on' => '2026-11-30',
        ...$overrides,
    ];
}

function expenseRecordStaff(Organization $org, User $owner, Property $delegated): User
{
    $role = SubRole::create([
        'organization_id' => $org->id,
        'name' => 'Collector',
        'slug' => 'collector-'.Str::random(4),
        'created_by' => $owner->id,
    ]);
    $role->subPermissions()->attach(
        SubPermission::where('key', SubPermissionKey::ExpenseRecord->value)->pluck('id')
    );

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($staff->id, ['sub_role_id' => $role->id, 'status' => 'active']);

    $membership = OrganizationUser::where('organization_id', $org->id)->where('user_id', $staff->id)->firstOrFail();
    Delegation::create([
        'organization_id' => $org->id,
        'organization_user_id' => $membership->id,
        'delegatable_type' => Property::class,
        'delegatable_id' => $delegated->id,
        'created_by' => $owner->id,
    ]);

    return $staff;
}

function expenseApproveStaff(Organization $org, User $owner): User
{
    $role = SubRole::create([
        'organization_id' => $org->id,
        'name' => 'Manager',
        'slug' => 'manager-'.Str::random(4),
        'created_by' => $owner->id,
    ]);
    $role->subPermissions()->attach(
        SubPermission::where('key', SubPermissionKey::ExpenseApprove->value)->pluck('id')
    );

    $staff = User::factory()->create(['onboarded_at' => now()]);
    $org->users()->attach($staff->id, ['sub_role_id' => $role->id, 'status' => 'active']);

    return $staff;
}

test('record-only staff auto-approve under the threshold and queue above it', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = expenseFlowOrg($owner);
    $org->settings = [...($org->settings ?? []), 'expense_approval_threshold' => '10000.00'];
    $org->save();
    $staff = expenseRecordStaff($org, $owner, $property);

    $this->actingAs($staff)
        ->post(expenseFlowUrl($org, '/expenses'), expenseFlowPayload($property, ['amount' => '2000.00']))
        ->assertRedirect(expenseFlowUrl($org, '/expenses/create'));
    expect(Expense::where('organization_id', $org->id)->value('status'))->toBe('approved');

    $this->actingAs($staff)
        ->post(expenseFlowUrl($org, '/expenses'), expenseFlowPayload($property, ['amount' => '15000.00']))
        ->assertRedirect(expenseFlowUrl($org, '/expenses/create'));

    $statuses = Expense::where('organization_id', $org->id)->orderBy('id')->pluck('status')->all();
    expect($statuses)->toBe(['approved', 'pending']);
});

test('record-only staff cannot touch the index or outside assets', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = expenseFlowOrg($owner);
    $away = $org->properties()->create([
        'name' => 'Far Block',
        'slug' => 'far-block-'.Str::random(4),
        'status' => 'active',
        'created_by' => $owner->id,
    ]);
    $staff = expenseRecordStaff($org, $owner, $property);

    $this->actingAs($staff)->get(expenseFlowUrl($org, '/expenses'))->assertRedirect();
    assertErrorToast();

    $this->actingAs($staff)
        ->from(expenseFlowUrl($org, '/expenses/create'))
        ->post(expenseFlowUrl($org, '/expenses'), expenseFlowPayload($away))
        ->assertRedirect();
    assertErrorToast();

    expect(Expense::where('organization_id', $org->id)->count())->toBe(0);
});

test('approve-only staff release pending expenses but cannot pay or edit', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = expenseFlowOrg($owner);
    $manager = expenseApproveStaff($org, $owner);

    $expense = Expense::create([
        'organization_id' => $org->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $property->id,
        'category' => 'renovation',
        'amount' => '50000.00',
        'currency' => 'KES',
        'spent_on' => '2026-11-30',
        'status' => 'pending',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($manager)
        ->post(expenseFlowUrl($org, "/expenses/{$expense->id}/approve"), ['note' => 'Verified.'])
        ->assertRedirect();
    expect($expense->fresh()->status)->toBe('approved');

    // Approve is not a second gate to pay: managers without expense.manage stop here.
    $this->actingAs($manager)
        ->post(expenseFlowUrl($org, "/expenses/{$expense->id}/pay"))
        ->assertRedirect();
    assertErrorToast();
    expect($expense->fresh()->status)->toBe('approved');

    // And they cannot rewrite history either.
    $this->actingAs($manager)
        ->put(expenseFlowUrl($org, "/expenses/{$expense->id}"), expenseFlowPayload($property, ['amount' => '1.00']))
        ->assertRedirect();
    expect((float) $expense->fresh()->amount)->toBe(50000.00);
});

test('owner pays an approved expense and sets the threshold', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = expenseFlowOrg($owner);

    $expense = Expense::create([
        'organization_id' => $org->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $property->id,
        'category' => 'cleaning',
        'amount' => '3000.00',
        'currency' => 'KES',
        'spent_on' => '2026-11-30',
        'status' => 'approved',
        'created_by' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->post(expenseFlowUrl($org, "/expenses/{$expense->id}/pay"))
        ->assertRedirect();
    expect($expense->fresh()->status)->toBe('paid');

    $this->actingAs($owner)
        ->put(expenseFlowUrl($org, '/expenses/settings'), ['approval_threshold' => '10000.00'])
        ->assertRedirect();
    expect($org->fresh()->expenseApprovalThreshold())->toBe('10000.00');
});

test('index filters by status and exposes the threshold', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = expenseFlowOrg($owner);

    foreach (['pending', 'approved', 'paid'] as $status) {
        Expense::create([
            'organization_id' => $org->id,
            'expenseable_type' => Property::class,
            'expenseable_id' => $property->id,
            'category' => 'other',
            'amount' => '100.00',
            'currency' => 'KES',
            'spent_on' => '2026-11-30',
            'status' => $status,
            'created_by' => $owner->id,
        ]);
    }

    $this->actingAs($owner)->get(expenseFlowUrl($org, '/expenses?status=pending'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.status', 'pending')
            ->has('expenses.data', 1)
            ->has('statuses', 3));
});

test('budget watch flags overspend and ignores pending rows', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = expenseFlowOrg($owner);
    $property->settings = ['monthly_budget' => '10000.00'];
    $property->save();

    $unit = $property->units()->create(['name' => 'A1', 'status' => 'occupied', 'created_by' => $owner->id]);

    foreach ([
        ['status' => 'approved', 'amount' => '6000.00', 'unit_id' => null],
        ['status' => 'paid', 'amount' => '5000.00', 'unit_id' => $unit->id],
        ['status' => 'pending', 'amount' => '99999.00', 'unit_id' => null],
    ] as $row) {
        Expense::create([
            'organization_id' => $org->id,
            'expenseable_type' => Property::class,
            'expenseable_id' => $property->id,
            'unit_id' => $row['unit_id'],
            'category' => 'maintenance',
            'amount' => $row['amount'],
            'currency' => 'KES',
            'spent_on' => today()->toDateString(),
            'status' => $row['status'],
            'created_by' => $owner->id,
        ]);
    }

    $watch = app(ExpenseService::class)->budgetWatch((int) $org->id);

    expect($watch)->toHaveCount(1)
        ->and($watch[0]['budget'])->toBe('10000.00')
        ->and($watch[0]['spent_mtd'])->toBe('11000.00')
        ->and($watch[0]['over'])->toBeTrue();
});

test('budgets update per property and clear on null', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = expenseFlowOrg($owner);

    $this->actingAs($owner)
        ->put(expenseFlowUrl($org, '/expenses/budgets'), [
            'budgets' => [['property_id' => $property->id, 'monthly_budget' => '25000.00']],
        ])
        ->assertRedirect();
    expect($property->fresh()->settings['monthly_budget'])->toBe('25000.00');

    $this->actingAs($owner)
        ->put(expenseFlowUrl($org, '/expenses/budgets'), [
            'budgets' => [['property_id' => $property->id, 'monthly_budget' => null]],
        ])
        ->assertRedirect();
    expect($property->fresh()->settings['monthly_budget'] ?? null)->toBeNull();

    // Foreign properties cannot be touched through this org.
    $other = User::factory()->create(['onboarded_at' => now()]);
    [$org2, $away] = expenseFlowOrg($other);
    $this->actingAs($owner)
        ->from(expenseFlowUrl($org, '/expenses'))
        ->put(expenseFlowUrl($org, '/expenses/budgets'), [
            'budgets' => [['property_id' => $away->id, 'monthly_budget' => '1.00']],
        ])
        ->assertRedirect()
        ->assertInvalid(['budgets.0.property_id']);
    expect($away->fresh()->settings['monthly_budget'] ?? null)->toBeNull();
});
