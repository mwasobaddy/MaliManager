<?php

use App\Actions\Expenses\GenerateRecurringExpenses;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Property;
use App\Models\RecurringExpense;
use App\Models\User;
use App\Services\TenantService;
use Carbon\CarbonImmutable;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function recurringOrg(User $owner): array
{
    $org = app(TenantService::class)->createOrganization(
        owner: $owner,
        name: 'Recurring Estates',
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

function makeTemplate(Organization $org, Property $property, User $owner, array $overrides = []): RecurringExpense
{
    $template = RecurringExpense::create([
        'organization_id' => $org->id,
        'expenseable_type' => Property::class,
        'expenseable_id' => $property->id,
        'name' => 'Caretaker salary',
        'category' => 'cleaning',
        'amount' => '20000.00',
        'currency' => 'KES',
        'day_of_month' => 5,
        'is_active' => true,
        'created_by' => $owner->id,
        ...$overrides,
    ]);
    // Generation simulates past months: the template must predate them.
    RecurringExpense::whereKey($template->id)->update(['created_at' => '2026-01-01 00:00:00']);

    return $template->fresh();
}

test('due templates generate one approved row on their day', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = recurringOrg($owner);
    makeTemplate($org, $property, $owner, ['day_of_month' => 5]);

    $result = app(GenerateRecurringExpenses::class)->handle(CarbonImmutable::parse('2026-11-05'));

    expect($result)->toBe(['generated' => 1, 'skipped' => 0]);

    $expense = Expense::where('organization_id', $org->id)->firstOrFail();
    expect($expense->status)->toBe('approved')
        ->and($expense->spent_on->toDateString())->toBe('2026-11-05')
        ->and((float) $expense->amount)->toBe(20000.00)
        ->and($expense->expenseable_id)->toBe($property->id);
});

test('generation waits for the due day and never double-posts a month', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = recurringOrg($owner);
    makeTemplate($org, $property, $owner, ['day_of_month' => 20]);

    $early = app(GenerateRecurringExpenses::class)->handle(CarbonImmutable::parse('2026-11-05'));
    expect($early)->toBe(['generated' => 0, 'skipped' => 1]);
    expect(Expense::where('organization_id', $org->id)->count())->toBe(0);

    $due = app(GenerateRecurringExpenses::class)->handle(CarbonImmutable::parse('2026-11-20'));
    expect($due)->toBe(['generated' => 1, 'skipped' => 0]);

    $retry = app(GenerateRecurringExpenses::class)->handle(CarbonImmutable::parse('2026-11-25'));
    expect($retry)->toBe(['generated' => 0, 'skipped' => 0]);
    expect(Expense::where('organization_id', $org->id)->count())->toBe(1);

    $nextMonth = app(GenerateRecurringExpenses::class)->handle(CarbonImmutable::parse('2026-12-20'));
    expect($nextMonth)->toBe(['generated' => 1, 'skipped' => 0]);
    expect(Expense::where('organization_id', $org->id)->count())->toBe(2);
});

test('paused templates generate nothing', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    [$org, $property] = recurringOrg($owner);
    makeTemplate($org, $property, $owner, ['day_of_month' => 1, 'is_active' => false]);

    $result = app(GenerateRecurringExpenses::class)->handle(CarbonImmutable::parse('2026-11-15'));

    expect($result['generated'])->toBe(0);
    expect(Expense::where('organization_id', $org->id)->count())->toBe(0);
});
