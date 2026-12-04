<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BankStatementLine;
use App\Models\Organization;
use App\Models\OwnerPayout;

/**
 * Fuzzy-match one bank/M-Pesa line to an unmatched paid payout. Amount and
 * currency must agree; reference and date raise the score.
 */
class BankStatementMatcher extends Service
{
    public function match(Organization $organization, BankStatementLine $line): bool
    {
        $matchedIds = BankStatementLine::query()
            ->where('organization_id', $organization->id)
            ->whereNotNull('matched_payout_id')
            ->pluck('matched_payout_id')
            ->all();

        $amount = (string) $line->amount;
        $tolerance = bccomp(bcmul($amount, '0.01', 2), '1.00', 2) === 1
            ? bcmul($amount, '0.01', 2)
            : '1.00';

        $candidates = OwnerPayout::query()
            ->where('organization_id', $organization->id)
            ->where('currency', strtoupper($line->currency))
            ->where('status', OwnerPayout::STATUS_PAID)
            ->whereNotIn('id', $matchedIds)
            ->whereBetween('amount', [
                bcsub($amount, $tolerance, 2),
                bcadd($amount, $tolerance, 2),
            ])
            ->get();

        $scored = $candidates
            ->map(fn (OwnerPayout $payout): array => ['payout' => $payout, 'score' => $this->score($line, $payout)])
            ->filter(fn (array $candidate): bool => $candidate['score'] >= 6)
            ->sortByDesc('score')
            ->values();

        if ($scored->count() !== 1) {
            return false;
        }

        $line->forceFill([
            'matched_payout_id' => $scored->first()['payout']->id,
            'status' => BankStatementLine::STATUS_MATCHED,
            'match_score' => min(99, $scored->first()['score']),
        ])->save();

        return true;
    }

    private function score(BankStatementLine $line, OwnerPayout $payout): int
    {
        $score = bccomp((string) $line->amount, (string) $payout->amount, 2) === 0 ? 5 : 3;
        $lineReference = $this->normalize((string) $line->reference);
        $payoutReference = $this->normalize((string) $payout->reference);

        if ($lineReference !== '' && $payoutReference !== '') {
            if ($lineReference === $payoutReference) {
                $score += 6;
            } elseif (str_contains($lineReference, $payoutReference) || str_contains($payoutReference, $lineReference)) {
                $score += 3;
            }
        }

        if ($payout->paid_on !== null) {
            $days = abs($line->statement_date->diffInDays($payout->paid_on));

            if ($days <= 3) {
                $score += 4;
            } elseif ($days <= 10) {
                $score += 2;
            } elseif ($line->statement_date->month === $payout->paid_on->month
                && $line->statement_date->year === $payout->paid_on->year) {
                $score += 1;
            }
        }

        return $score;
    }

    private function normalize(string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
    }
}
