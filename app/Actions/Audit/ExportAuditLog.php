<?php

declare(strict_types=1);

namespace App\Actions\Audit;

use App\Data\Audit\ExportAuditData;
use App\Services\AuditService;
use App\Services\Service;
use App\Support\CsvExport;

/**
 * The audit-log CSV, for both the platform log and an organization's own.
 *
 * The tenant scope is carried by the DTO rather than read from tenancy, so the
 * same action serves both controllers and a test can exercise either. Headers
 * and column order match the previous `AuditService::toCsv()` exactly.
 */
class ExportAuditLog extends Service
{
    /** Column picker source: the sheet lists these, the download keeps the ticked ones. */
    public const HEADERS = ['Time', 'Actor', 'Event', 'Category', 'Subject', 'Description', 'IP address'];

    public function __construct(private AuditService $audit) {}

    /**
     * The export rows in sheet order, before column selection: the CSV,
     * the PDF, and the auditor JSON API all read the same rows.
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function rows(ExportAuditData $data): array
    {
        $audits = $this->audit
            ->query(
                $data->filters,
                $data->tenantId,
                $this->audit->sortFrom($data->sortColumn, $data->sortDirection),
            )
            ->get();

        $rows = $audits->map(function ($audit): array {
            $row = $this->audit->transform($audit);

            return [
                $row['created_at'],
                $row['causer']['name'] ?? ($row['causer']['email'] ?? 'System'),
                $row['event'] ?? '',
                $row['log_name'] ?? '',
                $row['subject'] ? $row['subject']['type'].' #'.$row['subject']['id'] : '',
                $row['description'] ?? '',
                $row['ip_address'] ?? '',
            ];
        })->all();

        return ['headers' => self::HEADERS, 'rows' => $rows];
    }

    public function handle(ExportAuditData $data): CsvExport
    {
        $report = $this->rows($data);

        return CsvExport::fromSelectedColumns(
            'audit-log.csv',
            $report['headers'],
            $report['rows'],
            $data->columns,
        );
    }

    /**
     * The CSV plus a detached HMAC-SHA256 signature over its exact bytes.
     * Verify offline with `audit:verify-export`; the PDF export embeds the
     * same signature so a printed pack stays checkable.
     *
     * @return array{csv: CsvExport, signature: string, signed_at: string}
     */
    public function signed(ExportAuditData $data): array
    {
        $csv = $this->handle($data);

        return [
            'csv' => $csv,
            'signature' => static::signature($csv->content),
            'signed_at' => now()->toDateTimeString(),
        ];
    }

    public static function signature(string $content): string
    {
        return hash_hmac('sha256', $content, (string) config('app.key'));
    }
}
