<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Lease;
use App\Models\Organization;
use App\Models\Property;

/**
 * Who receives a property's owner statement. A property may name its own
 * email and phone recipients; otherwise the organization's owner accounts
 * receive it by email.
 */
class OwnerRecipientService extends Service
{
    public const SETTINGS_KEY = 'owner_recipients';

    public function __construct(private OwnerStatementTermsService $terms) {}

    /**
     * @return list<array{channel: string, address: string}>
     */
    public function forProperty(Organization $organization, Property $property): array
    {
        $configured = $this->raw($property);

        if ($configured === []) {
            return $this->forOrganization($organization);
        }

        return array_map(fn (string $value): array => $this->recipient($value), $configured);
    }

    /**
     * @return list<array{channel: string, address: string}>
     */
    public function forOrganization(Organization $organization): array
    {
        return $organization->owner()
            ->whereNotNull('users.email')
            ->pluck('users.email')
            ->map(fn ($email): array => ['channel' => 'email', 'address' => (string) $email])
            ->unique('address')
            ->values()
            ->all();
    }

    /**
     * @param  array<int>  $propertyIds
     * @return array{organization: list<array{channel: string, address: string}>, properties: list<array{id: int, name: string, raw: list<string>, effective: list<array{channel: string, address: string}>, management_fee_percent: string, terms: array<string, mixed>, currencies: list<string>}>}
     */
    public function optionsFor(Organization $organization, array $propertyIds): array
    {
        $properties = Property::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $propertyIds)
            ->orderBy('name')
            ->get(['id', 'name', 'settings']);

        $currencies = Lease::query()
            ->whereIn('property_id', $propertyIds)
            ->get(['property_id', 'currency'])
            ->groupBy('property_id')
            ->map(fn ($leases): array => $leases->pluck('currency')
                ->map(fn ($currency): string => strtoupper((string) $currency))
                ->unique()
                ->values()
                ->all());

        return [
            'organization' => $this->forOrganization($organization),
            'properties' => $properties->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
                'raw' => $this->raw($property),
                'effective' => $this->forProperty($organization, $property),
                'management_fee_percent' => $this->terms->feePercent($property),
                'terms' => $this->terms->settingsFor($property),
                'currencies' => $currencies->get($property->id, []),
            ])->all(),
        ];
    }

    /**
     * @return list<string>
     */
    public function raw(Property $property): array
    {
        $settings = $property->settings ?? [];
        $configured = $settings[self::SETTINGS_KEY] ?? [];

        if (! is_array($configured)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn ($value): string => trim((string) $value), $configured),
            fn (string $value): bool => $value !== '',
        ));
    }

    /**
     * Split a textarea into unique recipients, keeping emails and phones.
     *
     * @return list<string>
     */
    public function parse(string $text): array
    {
        $lines = preg_split('/[\r\n,]+/', $text) ?: [];

        return collect($lines)
            ->map(fn (string $line): string => trim($line))
            ->filter(fn (string $line): bool => $line !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{channel: string, address: string}
     */
    private function recipient(string $value): array
    {
        if (str_contains($value, '@')) {
            return ['channel' => 'email', 'address' => $value];
        }

        return [
            'channel' => 'sms',
            'address' => (string) preg_replace('/[^0-9+]/', '', $value),
        ];
    }
}
