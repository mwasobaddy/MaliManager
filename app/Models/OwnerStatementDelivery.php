<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One property's owner statement delivery for a month. The row owns the
 * recipient list, the share token used and the per-property result.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $kind
 * @property int|null $property_id
 * @property int $year
 * @property int $month
 * @property string|null $run_id
 * @property int|null $share_id
 * @property array<int, string>|null $recipients
 * @property string|null $channel
 * @property string|null $address
 * @property string $status
 * @property string|null $error
 * @property int $attempts
 * @property Carbon|null $sent_at
 */
class OwnerStatementDelivery extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'organization_id',
        'kind',
        'property_id',
        'year',
        'month',
        'run_id',
        'share_id',
        'recipients',
        'channel',
        'address',
        'status',
        'error',
        'attempts',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'recipients' => 'array',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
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

    public function share(): BelongsTo
    {
        return $this->belongsTo(DocumentShare::class, 'share_id');
    }
}
