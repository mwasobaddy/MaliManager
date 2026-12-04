<?php

namespace App\Http\Controllers\Searcher;

use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\Person;
use App\Services\DocumentSharing;
use App\Services\RentArrearsService;
use App\Support\PaymentPlanPresenter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tenant's money page: what each active tenancy still owes, how to
 * pay it and the receipts already received.
 */
class TenantPaymentsController extends Controller
{
    public function index(Request $request, RentArrearsService $arrears): Response
    {
        $user = $request->user();
        $person = $user?->person_id !== null ? Person::find($user->person_id) : null;

        $leases = $person !== null
            ? Lease::forPerson($person)
                ->where('status', 'active')
                ->with(['property.organization.mpesaSetting', 'unit', 'organization'])
                ->orderByDesc('starts_at')
                ->get()
            : collect();

        $balances = $arrears->balancesFor($leases);
        $plans = PaymentPlan::query()
            ->whereIn('lease_id', $leases->modelKeys())
            ->where('status', PaymentPlan::STATUS_ACTIVE)
            ->with('installments')
            ->get()
            ->keyBy('lease_id');

        $rows = $leases->map(function (Lease $lease) use ($balances, $plans): array {
            $balance = $balances[$lease->id] ?? null;
            $plan = $plans->get($lease->id);

            return [
                'id' => $lease->id,
                'property_name' => $lease->property?->name,
                'unit_name' => $lease->unit?->name,
                'currency' => $lease->currency ?? 'KES',
                'outstanding' => $balance['outstanding'] ?? '0.00',
                'due_on' => $balance['latest_due_date'] ?? null,
                'can_stk' => ($lease->organization?->mpesaSetting?->isConfigured() ?? false)
                    && bccomp((string) ($balance['outstanding'] ?? '0.00'), '0', 2) === 1
                    && filled($lease->person?->phone ?? $user->phone),
                'payment_details' => $lease->organization?->paymentDetails(),
                'payment_plan' => $plan !== null
                    ? [
                        ...PaymentPlanPresenter::summary($plan),
                        'schedule' => PaymentPlanPresenter::schedule($plan),
                    ]
                    : null,
            ];
        })->all();

        $receipts = $person !== null
            ? Payment::query()
                ->whereIn('lease_id', $leases->modelKeys())
                ->where('status', 'received')
                ->with(['lease.unit:id,name', 'lease.property:id,name'])
                ->orderByDesc('paid_on')
                ->orderByDesc('id')
                ->paginate(20, ['*'], 'receipt_page')
                ->withQueryString()
            : null;

        return Inertia::render('searcher/payments', [
            'leases' => $rows,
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
