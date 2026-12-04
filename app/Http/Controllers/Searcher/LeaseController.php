<?php

namespace App\Http\Controllers\Searcher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Searcher\LeaseListRequest;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Person;
use App\Services\DocumentSharing;
use App\Services\RentArrearsService;
use App\Support\LeaseAgreementTemplate;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class LeaseController extends Controller
{
    /**
     * Show the searcher's own rental history across all organizations.
     */
    public function index(LeaseListRequest $request): Response
    {
        $user = $request->user();

        $person = $user?->person_id
            ? Person::find($user->person_id)
            : null;

        $leases = $person
            ? Lease::forPerson($person)
                ->with(['property', 'unit', 'organization', 'pendingMoveOutNotice'])
                ->orderByDesc('starts_at')
                ->get()
            : collect();

        $balances = app(RentArrearsService::class)->balancesFor($leases);
        $leases = $leases
            ->map(function (Lease $lease) use ($balances, $user): array {
                $balance = $balances[$lease->id] ?? null;
                $notice = $lease->relationLoaded('pendingMoveOutNotice')
                    ? $lease->pendingMoveOutNotice
                    : null;
                $agreementShare = filled($lease->agreement_text)
                    ? app(DocumentSharing::class)->for($lease, $user)
                    : null;

                return [
                    'id' => $lease->id,
                    'property_name' => $lease->property?->name,
                    'unit_name' => $lease->unit?->name,
                    'organization_name' => $lease->organization?->name,
                    'starts_at' => $lease->starts_at?->toDateString(),
                    'ends_at' => $lease->ends_at?->toDateString(),
                    'rent_amount' => $lease->rent_amount,
                    'rent_frequency' => $lease->rent_frequency,
                    'currency' => $lease->currency,
                    'deposit' => $lease->deposit,
                    'agreement_text' => filled($lease->agreement_text)
                        ? LeaseAgreementTemplate::render((string) $lease->agreement_text, $lease)
                        : null,
                    'agreement_share_id' => $agreementShare?->id,
                    'agreement_share_url' => $agreementShare !== null
                        ? app(DocumentSharing::class)->url($agreementShare)
                        : null,
                    'agreement_pdf_url' => $agreementShare !== null
                        ? app(DocumentSharing::class)->pdfUrl($agreementShare)
                        : null,
                    'status' => $lease->status,
                    'duration_in_days' => $lease->durationInDays(),
                    'total_cost' => $lease->totalCost(),
                    'is_active' => $lease->isActive(),
                    'outstanding' => $balance['outstanding'] ?? '0.00',
                    'due_on' => $balance['latest_due_date'] ?? null,
                    'is_overdue' => $balance['overdue'] ?? false,
                    'payment_details' => $lease->organization?->paymentDetails(),
                    'can_stk' => ($lease->organization?->mpesaSetting?->isConfigured() ?? false)
                        && $lease->isActive()
                        && bccomp((string) ($balance['outstanding'] ?? '0.00'), '0', 2) === 1
                        && filled($lease->person?->phone),
                    'move_out_notice' => $notice === null ? null : [
                        'id' => $notice->id,
                        'move_out_date' => $notice->move_out_date->toDateString(),
                        'note' => $notice->note,
                    ],
                ];
            });

        $leaseIds = $leases->pluck('id')->all();

        $receipts = $leaseIds === []
            ? null
            : Payment::query()
                ->whereIn('lease_id', $leaseIds)
                ->where('status', 'received')
                ->with(['lease.unit:id,name', 'lease.property:id,name'])
                ->orderByDesc('paid_on')
                ->orderByDesc('id')
                ->paginate(20, ['*'], 'receipt_page')
                ->withQueryString();

        return Inertia::render('searcher/rentals', [
            'leases' => $leases,
            'receipts' => $receipts?->getCollection()->map(function (Payment $payment) use ($user): array {
                $share = app(DocumentSharing::class)->for($payment, $user);

                return [
                    'id' => $payment->id,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                    'paid_on' => $payment->paid_on?->toDateString(),
                    'method' => $payment->method,
                    'reference' => $payment->reference,
                    'unit_name' => $payment->lease?->unit?->name,
                    'property_name' => $payment->lease?->property?->name,
                    'receipt_url' => route('searcher.receipts.show', $payment),
                    'share_id' => $share->id,
                    'share_url' => app(DocumentSharing::class)->url($share),
                    'pdf_url' => app(DocumentSharing::class)->pdfUrl($share),
                ];
            })->all() ?? [],
            'receipt_pagination' => $this->receiptPagination($receipts),
        ]);
    }

    private function receiptPagination(?LengthAwarePaginator $paginator): ?array
    {
        if ($paginator === null) {
            return null;
        }

        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'prev_url' => $paginator->previousPageUrl(),
            'next_url' => $paginator->nextPageUrl(),
        ];
    }
}
