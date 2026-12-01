<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Delivery log and in-app centre in one row: every fan-out send writes
 * its channel, status, and error here, and the notification centre reads
 * the same rows back. `read_at` only matters for the centre; mail/SMS
 * rows are proof of delivery, not an inbox.
 */
class Notification extends Model
{
    public const CHANNEL_IN_APP = 'in_app';

    public const CHANNEL_MAIL = 'mail';

    public const CHANNEL_SMS = 'sms';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /** Events with a per-recipient channel preference. */
    public const EVENTS = [
        'rent_reminder',
        'billing_reminder',
        'weekly_digest',
        'board_pack',
        'operational_notice',
    ];

    protected $fillable = [
        'organization_id',
        'user_id',
        'phone',
        'event',
        'channel',
        'subject',
        'body',
        'status',
        'error',
        'metadata',
        'read_at',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'read_at' => 'datetime',
            'sent_at' => 'datetime',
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

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }
}
