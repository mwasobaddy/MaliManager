<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One caretaker's daily cash close. `expected_total` is the cash the
 * system saw them record, `counted_total` is what they physically
 * counted, and `discrepancy` is counted minus expected.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property Carbon $handover_date
 * @property string $expected_total
 * @property string $recorded_total
 * @property string $offline_cash_total
 * @property string $offline_recorded_total
 * @property string $counted_total
 * @property string $discrepancy
 * @property int $payment_count
 * @property int $offline_payment_count
 * @property array<int, string>|null $offline_client_uuids
 * @property string|null $note
 * @property string $status
 * @property int|null $acknowledged_by
 * @property Carbon|null $acknowledged_at
 */
class CashHandover extends Model
{
    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_ACKNOWLEDGED = 'acknowledged';

    protected $fillable = [
        'organization_id',
        'user_id',
        'handover_date',
        'expected_total',
        'recorded_total',
        'offline_cash_total',
        'offline_recorded_total',
        'offline_client_uuids',
        'counted_total',
        'discrepancy',
        'payment_count',
        'offline_payment_count',
        'note',
        'status',
        'acknowledged_by',
        'acknowledged_at',
    ];

    protected function casts(): array
    {
        return [
            'handover_date' => 'date',
            'expected_total' => 'decimal:2',
            'recorded_total' => 'decimal:2',
            'offline_cash_total' => 'decimal:2',
            'offline_recorded_total' => 'decimal:2',
            'counted_total' => 'decimal:2',
            'discrepancy' => 'decimal:2',
            'payment_count' => 'integer',
            'offline_payment_count' => 'integer',
            'offline_client_uuids' => 'array',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged_at !== null;
    }
}
