<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The frozen owner statement for one property and month, including its
 * expenses and totals. Written when the month is closed and removed when
 * it is reopened.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property int $year
 * @property int $month
 * @property array<string, mixed> $payload
 */
class OwnerStatementSnapshot extends Model
{
    protected $fillable = [
        'organization_id',
        'property_id',
        'year',
        'month',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'payload' => 'array',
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
}
