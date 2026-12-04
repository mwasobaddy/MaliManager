<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One unit's meter reading for one service (Water, Electricity, Gas). The
 * matching one-time lease extra is the billed charge; this row keeps the
 * previous/current/rate trail the charge itself cannot.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $lease_id
 * @property int $unit_id
 * @property int|null $lease_additional_charge_id
 * @property string $name
 * @property string $previous_reading
 * @property string $current_reading
 * @property bool $is_reset
 * @property string $consumption
 * @property string $rate
 * @property string $amount
 * @property string $currency
 * @property Carbon $read_on
 * @property int|null $created_by
 */
class MeterReading extends Model
{
    protected $fillable = [
        'organization_id',
        'lease_id',
        'unit_id',
        'lease_additional_charge_id',
        'name',
        'previous_reading',
        'current_reading',
        'is_reset',
        'consumption',
        'rate',
        'amount',
        'currency',
        'read_on',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'previous_reading' => 'decimal:2',
            'current_reading' => 'decimal:2',
            'is_reset' => 'boolean',
            'consumption' => 'decimal:2',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
            'read_on' => 'date',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(LeaseAdditionalCharge::class, 'lease_additional_charge_id');
    }
}
