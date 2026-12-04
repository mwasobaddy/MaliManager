<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Organization;
use App\Models\Property;
use App\Support\StorageLayout;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Letterhead shown on tenant and owner statements. Organization settings
 * hold the defaults; a property may override any field (or inherit it).
 * Logos are public brand assets, so they live on the public disk rather
 * than the private tenant-document disk.
 */
class StatementBrandingService extends Service
{
    public const SETTINGS_KEY = 'statement_brand';

    /** @var list<string> */
    private const FIELDS = ['display_name', 'address', 'phone', 'email', 'footer', 'logo_path'];

    /**
     * Effective letterhead for a property (or the organization when null).
     *
     * @return array{display_name: string, address: string|null, phone: string|null, email: string|null, footer: string|null, logo_url: string|null, logo_data_uri: string|null}
     */
    public function forProperty(Organization $organization, ?Property $property = null, bool $withLogoData = false): array
    {
        $merged = [];
        $organizationBrand = $this->raw($organization);
        $propertyBrand = $property !== null ? $this->raw($property) : [];

        foreach (self::FIELDS as $field) {
            $merged[$field] = filled($propertyBrand[$field] ?? null)
                ? $propertyBrand[$field]
                : ($organizationBrand[$field] ?? null);
        }

        $address = trim(implode(', ', array_filter([
            $property?->address,
            $property?->city,
        ])));

        $logoPath = filled($merged['logo_path'] ?? null) ? (string) $merged['logo_path'] : null;

        return [
            'display_name' => (string) ($merged['display_name'] ?: $organization->name),
            'address' => filled($merged['address'] ?? null) ? (string) $merged['address'] : ($address !== '' ? $address : null),
            'phone' => filled($merged['phone'] ?? null) ? (string) $merged['phone'] : $organization->phone,
            'email' => filled($merged['email'] ?? null) ? (string) $merged['email'] : $organization->email,
            'footer' => filled($merged['footer'] ?? null) ? (string) $merged['footer'] : null,
            'logo_url' => $logoPath !== null ? Storage::disk('public')->url($logoPath) : null,
            'logo_data_uri' => $withLogoData ? $this->dataUri($logoPath) : null,
        ];
    }

    /**
     * Editable values for the letterhead sheet: organization defaults and
     * each property's own overrides (null means "inherit").
     *
     * @param  array<int>  $propertyIds
     * @return array{organization: array<string, mixed>, properties: list<array{id: int, name: string, brand: array<string, mixed>, effective: array<string, mixed>}>}
     */
    public function optionsFor(Organization $organization, array $propertyIds): array
    {
        $properties = Property::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $propertyIds)
            ->orderBy('name')
            ->get(['id', 'name', 'address', 'city', 'settings']);

        return [
            'organization' => $this->raw($organization),
            'organization_effective' => $this->forProperty($organization),
            'properties' => $properties->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
                'brand' => $this->raw($property),
                'effective' => $this->forProperty($organization, $property),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(
        Organization $organization,
        ?Property $property,
        array $data,
        ?UploadedFile $logo = null,
        bool $removeLogo = false,
    ): array {
        $model = $property ?? $organization;
        $settings = $model->settings ?? [];
        $brand = is_array($settings[self::SETTINGS_KEY] ?? null) ? $settings[self::SETTINGS_KEY] : [];

        foreach (['display_name', 'address', 'phone', 'email', 'footer'] as $field) {
            $value = $data[$field] ?? null;
            $brand[$field] = filled($value) ? trim((string) $value) : null;
        }

        if ($removeLogo) {
            $this->deleteLogo($brand['logo_path'] ?? null);
            $brand['logo_path'] = null;
        }

        if ($logo !== null) {
            $this->deleteLogo($brand['logo_path'] ?? null);
            $brand['logo_path'] = $this->storeLogo($organization, $property, $logo);
        }

        $settings[self::SETTINGS_KEY] = $brand;
        $model->settings = $settings;
        $this->save($model);

        return $this->forProperty($organization, $property);
    }

    /**
     * @return array<string, mixed>
     */
    private function raw(Organization|Property $model): array
    {
        $settings = $model->settings ?? [];
        $brand = $settings[self::SETTINGS_KEY] ?? [];

        return is_array($brand) ? $brand : [];
    }

    private function storeLogo(Organization $organization, ?Property $property, UploadedFile $logo): string
    {
        $name = 'logo-'.($property?->id ?? 'org').'-'.Str::lower(Str::random(8)).'.'.$logo->extension();

        return $logo->storeAs(StorageLayout::brandingPath($organization), $name, 'public');
    }

    private function deleteLogo(?string $path): void
    {
        if (filled($path) && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    private function dataUri(?string $path): ?string
    {
        if ($path === null || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';
        $contents = Storage::disk('public')->get($path);

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }
}
