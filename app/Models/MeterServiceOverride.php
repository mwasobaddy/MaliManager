<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A property's optional override of an organization meter service. A null
 * field inherits the organization default.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property int $meter_service_id
 * @property string|null $unit_of_measure
 * @property string|null $default_rate
 */
class MeterServiceOverride extends Model
{
    protected $fillable = [
        'organization_id',
        'property_id',
        'meter_service_id',
        'unit_of_measure',
        'default_rate',
    ];

    protected function casts(): array
    {
        return [
            'default_rate' => 'decimal:2',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(MeterService::class, 'meter_service_id');
    }
}
