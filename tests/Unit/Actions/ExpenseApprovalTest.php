<?php

use App\Actions\Expenses\ApproveExpense;
use App\Actions\Expenses\CreateExpense;
use App\Actions\Expenses\MarkExpensePaid;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Property;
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

function approvalOrg(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Approval Estates',
        plan: Plan::where('slug', 'free')->firstOrFail(),
    );
    $property = $org->properties()->create([
        'name' => 'Block A',
        'slug' => 'block-a',
        'status' => 'active',
        'created_by' => $owner->id,
    ]);

    return [$org, $property];
}

function pendingExpense(Organization $org, Property $property, User $owner, array $overrides = []): Expense
{
    return Expense::create([
        'tenant_id' => $org->tenant_id,
        'organization_id' => $org->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $property->id,
        'category' => 'maintenance',
        'amount' => '5000.00',
        'currency' => 'KES',
        'spent_on' => today()->toDateString(),
        'status' => 'pending',
        'created_by' => $owner->id,
        ...$overrides,
    ]);
}

test('approve releases a pending expense with an audit trail', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = approvalOrg($owner);
    $expense = pendingExpense($org, $property, $owner);

    $result = app(ApproveExpense::class)->handle($expense, $owner, ['note' => 'Looks right.']);

    expect($result->status)->toBe('approved')
        ->and($result->approved_by)->toBe($owner->id)
        ->and($result->approved_at)->not->toBeNull()
        ->and($result->approval_note)->toBe('Looks right.');
});

test('approve is idempotent for released rows', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = approvalOrg($owner);
    $expense = pendingExpense($org, $property, $owner);

    $first = app(ApproveExpense::class)->handle($expense, $owner);
    $second = app(ApproveExpense::class)->handle($first->fresh(), $owner, ['note' => 'Second attempt.']);

    expect($second->approval_note)->toBeNull()
        ->and(Expense::where('organization_id', $org->id)->count())->toBe(1);
});

test('pay moves approved to paid and refuses pending', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = approvalOrg($owner);
    $expense = pendingExpense($org, $property, $owner);

    expect(fn () => app(MarkExpensePaid::class)->handle($expense, $owner))
        ->toThrow(HttpException::class);

    $approved = app(ApproveExpense::class)->handle($expense, $owner);
    $paid = app(MarkExpensePaid::class)->handle($approved->fresh(), $owner);

    expect($paid->status)->toBe('paid')
        ->and($paid->paid_at)->not->toBeNull();
});

test('created expenses keep their tenant', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = approvalOrg($owner);
    tenancy()->initialize($org->tenant);

    $expense = app(CreateExpense::class)->handle($owner, (int) $org->id, [
        'expenseable_type' => 'property',
        'expenseable_id' => $property->id,
        'category' => 'cleaning',
        'amount' => '1200.00',
        'currency' => 'KES',
        'spent_on' => today()->toDateString(),
    ]);

    expect($expense->tenant_id)->toBe($org->tenant_id)
        ->and($expense->status)->toBe('approved')
        ->and($expense->approved_by)->toBe($owner->id);
});
