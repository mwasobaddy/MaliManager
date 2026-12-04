<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Organization;
use App\Models\Property;
use Carbon\CarbonImmutable;

/**
 * One month across every property: totals by currency plus a per-property
 * table. Each property still honours its own locked snapshot, fee and
 * recipient configuration.
 */
class CombinedOwnerStatementService extends Service
{
    /** @var list<string> */
    private const SECTION_FIELDS = [
        'rent_collected',
        'utility_collected',
        'fee_collected',
        'collected',
        'expenses',
        'net',
        'management_fee_base',
        'management_fee_vat',
        'management_fee',
        'reserve',
        'reserve_release',
        'reserve_balance',
        'opening_balance',
        'distribution',
        'outstanding',
    ];

    public function __construct(
        private OwnerStatementService $statements,
        private StatementBrandingService $branding,
    ) {}

    /**
     * @param  array<int>  $propertyIds  Empty reads every organization property (public share).
     * @return array<string, mixed>
     */
    public function forOrganization(Organization $organization, int $year, int $month, array $propertyIds = [], bool $withPdfBranding = false): array
    {
        $properties = Property::query()
            ->where('organization_id', $organization->id)
            ->when($propertyIds !== [], fn ($query) => $query->whereIn('id', $propertyIds))
            ->orderBy('name')
            ->get(['id', 'name', 'address', 'city', 'settings', 'organization_id']);

        $statements = $properties->map(fn (Property $property): array => $this->statements
            ->forProperty($organization, $property, $year, $month, $withPdfBranding))->all();

        $sections = [];

        foreach ($statements as $statement) {
            foreach ($statement['sections'] as $section) {
                $currency = (string) $section['currency'];
                $sections[$currency] ??= $this->emptySection($currency);

                foreach (self::SECTION_FIELDS as $field) {
                    $sections[$currency][$field] = bcadd(
                        (string) ($sections[$currency][$field] ?? '0.00'),
                        (string) ($section[$field] ?? '0.00'),
                        2,
                    );
                }
            }
        }

        $propertyRows = [];

        foreach ($statements as $statement) {
            $propertyRows[] = [
                'id' => $statement['property']['id'],
                'name' => $statement['property']['name'],
                'address' => $statement['property']['address'] ?? null,
                'city' => $statement['property']['city'] ?? null,
                'frozen' => (bool) ($statement['frozen'] ?? false),
                'sections' => array_map(
                    fn (array $section): array => [
                        'currency' => $section['currency'],
                        'collected' => $section['collected'] ?? '0.00',
                        'expenses' => $section['expenses'] ?? '0.00',
                        'management_fee_base' => $section['management_fee_base'] ?? '0.00',
                        'management_fee_vat' => $section['management_fee_vat'] ?? '0.00',
                        'management_fee' => $section['management_fee'] ?? '0.00',
                        'reserve' => $section['reserve'] ?? '0.00',
                        'reserve_release' => $section['reserve_release'] ?? '0.00',
                        'reserve_balance' => $section['reserve_balance'] ?? '0.00',
                        'opening_balance' => $section['opening_balance'] ?? '0.00',
                        'distribution' => $section['distribution'] ?? '0.00',
                        'outstanding' => $section['outstanding'] ?? '0.00',
                    ],
                    $statement['sections'],
                ),
            ];
        }

        $start = CarbonImmutable::create($year, max(1, min(12, $month)), 1);

        return [
            'organization' => $organization->only('id', 'name', 'slug'),
            'period' => ['year' => $year, 'month' => (int) $month],
            'month_label' => $start->translatedFormat('F Y'),
            'branding' => $this->branding->forProperty($organization, null, $withPdfBranding),
            'frozen' => $statements !== [] && collect($statements)->every(fn (array $statement): bool => (bool) ($statement['frozen'] ?? false)),
            'sections' => array_values($sections),
            'properties' => $propertyRows,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function emptySection(string $currency): array
    {
        return [
            'currency' => $currency,
            'rent_collected' => '0.00',
            'utility_collected' => '0.00',
            'fee_collected' => '0.00',
            'collected' => '0.00',
            'expenses' => '0.00',
            'net' => '0.00',
            'management_fee_base' => '0.00',
            'management_fee_vat' => '0.00',
            'management_fee' => '0.00',
            'reserve' => '0.00',
            'reserve_release' => '0.00',
            'reserve_balance' => '0.00',
            'opening_balance' => '0.00',
            'distribution' => '0.00',
            'outstanding' => '0.00',
        ];
    }
}
