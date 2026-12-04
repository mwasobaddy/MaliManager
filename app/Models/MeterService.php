<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A default meter service for an organization: the label, the unit shown on
 * the round, and the rate prefilled for the current reading.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $unit_of_measure
 * @property string $default_rate
 * @property bool $is_active
 */
class MeterService extends Model
{
    /** @var array<string, array{unit: string}> */
    public const DEFAULTS = [
        'Water' => ['unit' => 'm³'],
        'Electricity' => ['unit' => 'kWh'],
        'Gas' => ['unit' => 'm³'],
    ];

    public static function seedDefaults(Organization $organization): void
    {
        foreach (self::DEFAULTS as $name => $default) {
            self::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'name' => $name],
                ['unit_of_measure' => $default['unit'], 'default_rate' => 0, 'is_active' => true],
            );
        }
    }

    protected $fillable = [
        'organization_id',
        'name',
        'unit_of_measure',
        'default_rate',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
