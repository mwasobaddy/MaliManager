<?php

namespace App\Http\Controllers\Searcher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Searcher\LeaseListRequest;
use App\Models\Lease;
use App\Models\Person;
use App\Services\RentArrearsService;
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
        $stkAvailable = (string) config('services.mpesa.shortcode') !== '';

        $leases = $leases
            ->map(function (Lease $lease) use ($balances, $stkAvailable): array {
                $balance = $balances[$lease->id] ?? null;
                $notice = $lease->relationLoaded('pendingMoveOutNotice')
                    ? $lease->pendingMoveOutNotice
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
                    'agreement_text' => $lease->agreement_text,
                    'status' => $lease->status,
                    'duration_in_days' => $lease->durationInDays(),
                    'total_cost' => $lease->totalCost(),
                    'is_active' => $lease->isActive(),
                    'outstanding' => $balance['outstanding'] ?? '0.00',
                    'is_overdue' => $balance['overdue'] ?? false,
                    'payment_details' => $lease->organization?->paymentDetails(),
                    'can_stk' => $stkAvailable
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

        return Inertia::render('searcher/rentals', [
            'leases' => $leases,
            'stk_available' => $stkAvailable,
        ]);
    }
}
