<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A recorded owner distribution for one property, month and currency.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property int $year
 * @property int $month
 * @property string $currency
 * @property string $amount
 * @property string $method
 * @property string|null $reference
 * @property string $status
 * @property Carbon|null $paid_on
 * @property string|null $notes
 */
class OwnerPayout extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'organization_id',
        'property_id',
        'year',
        'month',
        'currency',
        'amount',
        'method',
        'reference',
        'status',
        'paid_on',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'amount' => 'decimal:2',
            'paid_on' => 'date',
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
