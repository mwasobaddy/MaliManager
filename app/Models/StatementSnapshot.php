<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The frozen statement for one lease and month. `payload` is the complete
 * statement array at close time, so a closed month renders the same figures
 * even if payments or lease terms change later.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $lease_id
 * @property int $year
 * @property int $month
 * @property string $currency
 * @property string $expected
 * @property string $paid
 * @property string $outstanding
 * @property string $advance
 * @property array<string, mixed> $payload
 */
class StatementSnapshot extends Model
{
    protected $fillable = [
        'organization_id',
        'lease_id',
        'year',
        'month',
        'currency',
        'expected',
        'paid',
        'outstanding',
        'advance',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'expected' => 'decimal:2',
            'paid' => 'decimal:2',
            'outstanding' => 'decimal:2',
            'advance' => 'decimal:2',
            'payload' => 'array',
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
}
