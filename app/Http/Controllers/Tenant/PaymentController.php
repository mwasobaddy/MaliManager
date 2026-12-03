<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Payments\AllocateUnmatchedPayment;
use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\AllocatePaymentRequest;
use App\Http\Requests\Tenant\DestroyPaymentRequest;
use App\Http\Requests\Tenant\PaymentIndexRequest;
use App\Http\Requests\Tenant\ResolvePaymentRequest;
use App\Http\Requests\Tenant\StorePaymentRequest;
use App\Http\Requests\Tenant\UpdatePaymentRequest;
use App\Models\Lease;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\SimpleWorkspaceService;
use App\Services\StaffService;
use App\Support\DeletionTier;
use App\Support\Fx;
use App\Support\PhoneNumber;
use App\Support\TenancyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function index(PaymentIndexRequest $request): Response
    {
        $status = $request->string('status')->toString();
        $actor = $request->user();
        $organization = TenancyContext::organization();

        if ($organization !== null && $organization->usesSimpleV2() && $actor !== null) {
            return Inertia::render('simple/money', app(SimpleWorkspaceService::class)->money($actor, $organization));
        }

        $payments = Payment::query()
            ->where('organization_id', TenancyContext::organization()?->id)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->with(['lease.occupant', 'lease.property', 'lease.unit'])
            ->orderByDesc('paid_on')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Payment $payment): array => [
                'id' => $payment->id,
                'lease_id' => $payment->lease_id,
                'tenant_name' => $payment->lease?->occupant?->name,
                'property_name' => $payment->lease?->property?->name,
                'unit_name' => $payment->lease?->unit?->name,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'paid_on' => $payment->paid_on?->toDateString(),
                'method' => $payment->method,
                'status' => $payment->status,
                'reference' => $payment->reference,
                'deletable' => DeletionTier::allows($actor, $organization, $payment),
            ]);

        return Inertia::render('organisation/payments/index', [
            'payments' => $payments,
            'statuses' => Payment::STATUSES,
            'summary' => $this->summary(TenancyContext::organization()?->id),
        ]);
    }

    /**
     * Lease candidates for the resolve-don't-select form: active leases
     * matching occupant, unit, property, phone, or a previous M-Pesa
     * reference. Narrow-grant holders only see their delegated properties.
     * Responds with up to 10 {id, name, unit, property, phone, rent} rows.
     */
    public function resolve(ResolvePaymentRequest $request, StaffService $staff): JsonResponse
    {
        $organization = TenancyContext::organization();
        $search = trim($request->string('search')->toString());
        $allowedProperties = $this->allowedPropertyIds($request->user(), $organization, $staff);

        $leases = Lease::query()
            ->where('leases.organization_id', $organization->id)
            ->where('leases.status', 'active')
            ->when($allowedProperties !== null, fn ($query) => $query->whereIn('leases.property_id', $allowedProperties))
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $phoneLikes = $this->phoneLikes($search);
                $query->where(function ($constraints) use ($like, $phoneLikes): void {
                    $constraints
                        ->whereHas('person', function ($person) use ($like, $phoneLikes): void {
                            $person->where(
                                fn ($name) => $name
                                    ->where('persons.first_name', 'like', $like)
                                    ->orWhere('persons.last_name', 'like', $like)
                                    ->orWhere('persons.email', 'like', $like)
                                    ->orWhere('persons.phone', 'like', $like)
                            );
                            foreach ($phoneLikes as $phoneLike) {
                                $person->orWhere('persons.phone', 'like', $phoneLike);
                            }
                        })
                        ->orWhereHas('unit', fn ($unit) => $unit->where('units.name', 'like', $like))
                        ->orWhereHas('property', fn ($property) => $property->where('properties.name', 'like', $like))
                        ->orWhereHas('payments', fn ($payment) => $payment
                            ->where('payments.reference', 'like', $like)
                            ->orWhere('payments.mpesa_receipt', 'like', $like));
                });
            })
            ->with(['person', 'unit', 'property'])
            ->orderBy('leases.id', 'desc')
            ->limit(10)
            ->get();

        return response()->json($leases->map(fn (Lease $lease): array => [
            'id' => $lease->id,
            'name' => $lease->person
                ? trim($lease->person->first_name.' '.$lease->person->last_name)
                : 'Lease #'.$lease->id,
            'unit' => $lease->unit?->name,
            'property' => $lease->property?->name,
            'phone' => $lease->person?->phone,
            'rent' => $lease->rent_amount !== null ? number_format((float) $lease->rent_amount, 2, '.', '') : null,
        ])->all());
    }

    public function create(): Response
    {
        return Inertia::render('organisation/payments/form', [
            'payment' => null,
        ]);
    }

    /**
     * Name the tenant behind a suspense M-Pesa receipt. The money is
     * already in; this only links it to a lease so it reduces that balance.
     */
    public function allocate(AllocatePaymentRequest $request, Payment $payment, AllocateUnmatchedPayment $allocate): RedirectResponse
    {
        $organization = TenancyContext::organization();
        abort_if($organization === null, 404);

        $allocate->handle($payment, $organization, (int) $request->validated()['lease_id'], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment allocated to the tenant.']);

        return back();
    }

    public function store(StorePaymentRequest $request, PaymentService $service, StaffService $staff): RedirectResponse|JsonResponse
    {
        $organization = TenancyContext::organization();
        $actor = $request->user();

        // Narrow-grant holders record only inside their delegated
        // properties; full managers keep the org-wide flow unchanged.
        if (! $actor->hasSubPermission($organization, SubPermissionKey::PaymentManage)) {
            $this->abortUnlessDelegated($actor, $organization, $staff, (int) $request->validated()['lease_id']);
        }

        $payment = $service->create(
            $request->user(),
            TenancyContext::organization()?->id,
            $request->validated(),
        );

        // The Simple sheet and the offline replay queue post JSON; the
        // response carries the id so the client can open the receipt.
        if ($request->expectsJson()) {
            return response()->json([
                'payment_id' => $payment->id,
                'duplicate' => ! $payment->wasRecentlyCreated,
            ], $payment->wasRecentlyCreated ? 201 : 200);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment recorded.']);

        // The Simple workspace records from a sheet and shows the receipt
        // in place, so the redirect carries the new payment back to Home.
        if ($organization !== null && $organization->usesSimpleV2()) {
            return redirect()->route('tenant.overview', ['receipt' => $payment->id]);
        }

        // Record-only holders loop back into a blank form so a caretaker
        // can keep receipting a queue; managers land on the index.
        if ($actor->hasSubPermission($organization, SubPermissionKey::PaymentManage)) {
            return redirect()->route('tenant.payments.index');
        }

        return redirect()->route('tenant.payments.create');
    }

    public function edit(Payment $payment): Response
    {
        abort_if($payment->organization_id !== TenancyContext::organization()?->id, 403);

        $payment->loadMissing(['lease.person', 'lease.unit', 'lease.property']);

        return Inertia::render('organisation/payments/form', [
            'payment' => [
                'id' => $payment->id,
                'lease_id' => $payment->lease_id,
                'lease_name' => $payment->lease
                    ? ($payment->lease->person
                        ? trim($payment->lease->person->first_name.' '.$payment->lease->person->last_name)
                        : 'Lease #'.$payment->lease->id)
                    : null,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'paid_on' => $payment->paid_on?->toDateString(),
                'period_start' => $payment->period_start?->toDateString(),
                'period_end' => $payment->period_end?->toDateString(),
                'method' => $payment->method,
                'reference' => $payment->reference,
                'status' => $payment->status,
                'notes' => $payment->notes,
            ],
        ]);
    }

    public function update(UpdatePaymentRequest $request, Payment $payment, PaymentService $service): RedirectResponse
    {
        abort_if($payment->organization_id !== TenancyContext::organization()?->id, 403);

        $service->update($payment, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment updated.']);

        return redirect()->route('tenant.payments.index');
    }

    public function destroy(DestroyPaymentRequest $request, Payment $payment, PaymentService $service): RedirectResponse
    {
        abort_if($payment->organization_id !== TenancyContext::organization()?->id, 403);

        abort_unless(DeletionTier::allows($request->user(), TenancyContext::organization(), $payment), 403);

        $service->softDelete($payment);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment removed.']);

        return redirect()->route('tenant.payments.index');
    }

    public function show(Request $request, Payment $payment): Response
    {
        $organization = TenancyContext::organization();

        abort_if($payment->organization_id !== $organization?->id, 403);

        $actor = $request->user();

        if ($organization !== null && $actor !== null && ! $actor->hasSubPermission($organization, SubPermissionKey::PaymentManage)) {
            abort_if($payment->lease_id === null, 403);

            $this->abortUnlessDelegated($actor, $organization, app(StaffService::class), (int) $payment->lease_id);
        }

        return Inertia::render('organisation/payments/receipt', [
            'tenantName' => $payment->lease?->occupant?->name ?? '—',
            'propertyName' => $payment->lease?->property?->name,
            'unitName' => $payment->lease?->unit?->name,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'paidOn' => $payment->paid_on?->toDateString(),
            'periodStart' => $payment->period_start?->toDateString(),
            'periodEnd' => $payment->period_end?->toDateString(),
            'method' => $payment->method,
            'reference' => $payment->reference,
            'status' => $payment->status,
            'notes' => $payment->notes,
        ]);
    }

    /**
     * Reconciliation summary for the index band: received buckets per
     * currency with a KES equivalent, the suspense queue (unlinked
     * M-Pesa receipts), and the auto-match rate over C2B receipts.
     *
     * @return array{received: list<array{currency: string, total: string, count: int}>, kes_equivalent: string, suspense: array{count: int, total: string}, c2b: array{total: int, matched: int, rate: ?float}}
     */
    private function summary(?int $organizationId): array
    {
        $received = Payment::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'received')
            ->selectRaw('currency, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('currency')
            ->get();

        $buckets = $received->map(fn ($row): array => [
            'currency' => $row->currency,
            'total' => number_format((float) $row->total, 2, '.', ''),
            'count' => (int) $row->count,
        ])->all();

        $kesEquivalent = '0.00';
        foreach ($buckets as $bucket) {
            $kesEquivalent = bcadd($kesEquivalent, Fx::toKes($bucket['total'], $bucket['currency']), 2);
        }

        $suspenseTotal = (float) Payment::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'pending')
            ->whereNotNull('mpesa_receipt')
            ->whereNull('lease_id')
            ->sum('amount');

        $c2bTotal = Payment::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('mpesa_receipt')
            ->count();

        $c2bMatched = Payment::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('mpesa_receipt')
            ->whereNotNull('lease_id')
            ->count();

        return [
            'received' => $buckets,
            'kes_equivalent' => $kesEquivalent,
            'suspense' => [
                'count' => Payment::query()
                    ->where('organization_id', $organizationId)
                    ->where('status', 'pending')
                    ->whereNotNull('mpesa_receipt')
                    ->whereNull('lease_id')
                    ->count(),
                'total' => number_format($suspenseTotal, 2, '.', ''),
            ],
            'c2b' => [
                'total' => $c2bTotal,
                'matched' => $c2bMatched,
                'rate' => $c2bTotal > 0 ? round($c2bMatched / $c2bTotal * 100, 1) : null,
            ],
        ];
    }

    /**
     * Extra LIKE patterns for phone input typed any way (0712…, 254…,
     * +254…): persons.phone is stored canonical E.164, so the trailing
     * digits minus the local prefix are matched instead. Minimum three
     * digits so a unit name like U1 never becomes a phone search.
     *
     * @return list<string>
     */
    private function phoneLikes(string $search): array
    {
        $likes = [];

        $normalized = PhoneNumber::normalize($search);
        if ($normalized !== null && ($suffix = PhoneNumber::suffix($normalized)) !== null) {
            $likes[] = "%{$suffix}%";
        }

        if (preg_match('/(\d[\d\s\-]*)$/', $search, $matches) === 1) {
            $digits = preg_replace('/\D/', '', $matches[1]) ?? '';
            $digits = preg_replace('/^(0|254)/', '', $digits) ?? '';
            if (strlen($digits) >= 3) {
                $likes[] = "%{$digits}%";
            }
        }

        return array_values(array_unique($likes));
    }

    /**
     * Property ids a narrow-grant actor may record against, or null when
     * the actor is not narrowed (owner or full manager: org-wide).
     *
     * @return list<int>|null
     */
    private function allowedPropertyIds(mixed $actor, mixed $organization, StaffService $staff): ?array
    {
        if ($actor->hasSubPermission($organization, SubPermissionKey::PaymentManage)) {
            return null;
        }

        return $staff->delegatedPropertyIds($actor->membershipFor($organization));
    }

    private function abortUnlessDelegated(mixed $actor, mixed $organization, StaffService $staff, int $leaseId): void
    {
        $allowed = $this->allowedPropertyIds($actor, $organization, $staff);

        $propertyId = Lease::query()
            ->where('organization_id', $organization->id)
            ->whereKey($leaseId)
            ->value('property_id');

        abort_unless($propertyId !== null && in_array((int) $propertyId, $allowed ?? [], true), 422, 'That lease is outside your delegated properties.');
    }
}
