<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One bank/M-Pesa CSV import with matching counts and row errors.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $created_by
 * @property int $imported
 * @property int $matched
 * @property int $unmatched
 * @property int $skipped
 * @property array<int, array{row: int, message: string}>|null $errors
 */
class BankStatementImport extends Model
{
    protected $fillable = [
        'organization_id',
        'created_by',
        'imported',
        'matched',
        'unmatched',
        'skipped',
        'errors',
    ];

    protected function casts(): array
    {
        return [
            'imported' => 'integer',
            'matched' => 'integer',
            'unmatched' => 'integer',
            'skipped' => 'integer',
            'errors' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
