<?php

namespace App\Console\Commands;

use App\Models\EnterpriseInquiry;
use Illuminate\Console\Command;

/**
 * Triage enterprise callback requests for ops: newest first, with the
 * organization, contact, and notes needed before picking up the phone.
 * Status moves happen in the follow-up call, not here.
 */
class ListEnterpriseInquiries extends Command
{
    protected $signature = 'enterprise:inquiries {--status=new : Filter by status (new, contacted, closed, all)}';

    protected $description = 'List enterprise callback requests for ops triage';

    public function handle(): int
    {
        $status = (string) $this->option('status');

        $inquiries = EnterpriseInquiry::query()
            ->with(['organization:id,name,slug', 'user:id,name,email'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        if ($inquiries->isEmpty()) {
            $this->info('No enterprise inquiries.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Organization', 'Requested by', 'Phone', 'Status', 'Notes', 'Asked'],
            $inquiries->map(fn (EnterpriseInquiry $inquiry): array => [
                $inquiry->id,
                $inquiry->organization?->name ?? '—',
                $inquiry->user?->email ?? '—',
                $inquiry->phone ?? '—',
                $inquiry->status,
                str($inquiry->notes ?? '')->limit(60)->toString(),
                $inquiry->created_at?->toDateTimeString(),
            ])->all(),
        );

        return self::SUCCESS;
    }
}
