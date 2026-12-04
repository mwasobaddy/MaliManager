<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One tenant's statement delivery for a month: queued, sent, failed or
 * skipped, with the recipient and the share token used.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $lease_id
 * @property int $year
 * @property int $month
 * @property int|null $recipient_user_id
 * @property int|null $share_id
 * @property string|null $channel
 * @property string|null $phone
 * @property string|null $email
 * @property string $status
 * @property string|null $error
 * @property int $attempts
 * @property Carbon|null $sent_at
 */
class StatementDelivery extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'organization_id',
        'lease_id',
        'year',
        'month',
        'recipient_user_id',
        'share_id',
        'channel',
        'phone',
        'email',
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
            'attempts' => 'integer',
            'sent_at' => 'datetime',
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

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    public function share(): BelongsTo
    {
        return $this->belongsTo(DocumentShare::class, 'share_id');
    }
}
