<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One queued inspection-report recipient and its result.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $inspection_id
 * @property string|null $run_id
 * @property int|null $recipient_user_id
 * @property int|null $share_id
 * @property string $channel
 * @property string $address
 * @property string $status
 * @property string|null $error
 * @property int $attempts
 * @property Carbon|null $sent_at
 */
class InspectionReportDelivery extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'organization_id',
        'inspection_id',
        'run_id',
        'recipient_user_id',
        'share_id',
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
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function share(): BelongsTo
    {
        return $this->belongsTo(DocumentShare::class, 'share_id');
    }
}
