<?php

use App\Actions\Fx\RefreshFxRates;
use App\Models\FxRate;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\TenantService;
use App\Support\Fx;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    (new PlansSeeder)->run();
});

function fxPayload(array $rates = []): array
{
    return [
        'result' => 'success',
        'base_code' => 'KES',
        'rates' => ['USD' => 0.0077, 'EUR' => 0.0066, 'GBP' => 0.0061, ...$rates],
    ];
}

test('refresh stores reciprocal rates for held and major currencies', function () {
    Http::fake(['*' => Http::response(fxPayload(), 200)]);

    Payment::create([
        'organization_id' => app(TenantService::class)->createOrganization(
            owner: User::factory()->create(['onboarded_at' => now()]),
            name: 'Fx Estates',
            plan: Plan::where('slug', 'free')->firstOrFail(),
        )->id,
        'amount' => '100.00',
        'currency' => 'USD',
        'paid_on' => today()->toDateString(),
        'method' => 'card',
        'status' => 'received',
        'type' => 'rent',
    ]);

    $result = app(RefreshFxRates::class)->handle();

    expect($result['base'])->toBe('KES')
        ->and($result['updated'])->toBeGreaterThanOrEqual(3);

    $usd = FxRate::where('currency', 'USD')->firstOrFail();
    expect((float) $usd->rate_to_kes)->toBeGreaterThan(100)->toBeLessThan(200);
    expect(FxRate::where('currency', 'KES')->count())->toBe(0);

    // The summary conversion follows the refreshed rate.
    expect(Fx::toKes('100.00', 'USD'))->toBe(number_format(100 * (1 / 0.0077), 2, '.', ''));
});

test('failed or malformed fetch keeps existing rates', function () {
    FxRate::create(['currency' => 'USD', 'rate_to_kes' => '129.500000']);

    Http::fake(['*' => Http::response(null, 500)]);
    expect(app(RefreshFxRates::class)->handle())->toBe(['updated' => 0, 'base' => 'KES']);

    Http::fake(['*' => Http::response(['result' => 'success'], 200)]);
    expect(app(RefreshFxRates::class)->handle())->toBe(['updated' => 0, 'base' => 'KES']);

    expect(FxRate::where('currency', 'USD')->value('rate_to_kes'))->toBe('129.500000')
        ->and(Fx::toKes('100.00', 'USD'))->toBe('12950.00');
});
