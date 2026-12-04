<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One organization month that has been closed. Presence of a closed row is
 * the period lock: payments may not be created, edited or deleted inside it
 * until it is reopened.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $year
 * @property int $month
 * @property string $status
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property Carbon|null $reopened_at
 * @property int|null $reopened_by
 */
class StatementPeriod extends Model
{
    public const STATUS_CLOSED = 'closed';

    public const STATUS_REOPENED = 'reopened';

    protected $fillable = [
        'organization_id',
        'year',
        'month',
        'status',
        'closed_at',
        'closed_by',
        'reopened_at',
        'reopened_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'closed_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }
}
