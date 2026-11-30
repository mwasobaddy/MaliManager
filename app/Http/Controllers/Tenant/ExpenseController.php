<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Expenses\ApproveExpense;
use App\Actions\Expenses\CreateRecurringExpense;
use App\Actions\Expenses\DeleteRecurringExpense;
use App\Actions\Expenses\MarkExpensePaid;
use App\Actions\Expenses\UpdateRecurringExpense;
use App\Enums\SubPermissionKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ApproveExpenseRequest;
use App\Http\Requests\Tenant\DestroyExpenseRequest;
use App\Http\Requests\Tenant\DestroyRecurringExpenseRequest;
use App\Http\Requests\Tenant\ExpenseFormRequest;
use App\Http\Requests\Tenant\ExpenseIndexRequest;
use App\Http\Requests\Tenant\MarkExpensePaidRequest;
use App\Http\Requests\Tenant\StoreExpenseRequest;
use App\Http\Requests\Tenant\StoreRecurringExpenseRequest;
use App\Http\Requests\Tenant\UpdateExpenseBudgetsRequest;
use App\Http\Requests\Tenant\UpdateExpenseRequest;
use App\Http\Requests\Tenant\UpdateExpenseSettingsRequest;
use App\Http\Requests\Tenant\UpdateRecurringExpenseRequest;
use App\Models\Expense;
use App\Models\LandParcel;
use App\Models\Property;
use App\Models\RecurringExpense;
use App\Services\ExpenseService;
use App\Services\StaffService;
use App\Support\DeletionTier;
use App\Support\TenancyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organization-level expense records. Expenses target a Property or a
 * LandParcel (optionally a Unit inside that property) and carry an
 * optional receipt stored in the tenant folder layout.
 */
class ExpenseController extends Controller
{
    public function index(ExpenseIndexRequest $request): Response
    {
        $category = $request->string('category')->toString();
        $status = $request->string('status')->toString();
        $actor = $request->user();
        $organization = TenancyContext::organization();
        $service = app(ExpenseService::class);

        $expenses = Expense::query()
            ->where('organization_id', TenancyContext::organization()?->id)
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->with(['expenseable', 'unit:id,name'])
            ->withCount('media')
            ->orderByDesc('spent_on')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Expense $expense): array => [
                'id' => $expense->id,
                'asset_name' => $expense->expenseable?->name,
                'asset_type' => class_basename($expense->expenseable_type),
                'unit_name' => $expense->unit?->name,
                'category' => $expense->category,
                'amount' => $expense->amount,
                'currency' => $expense->currency,
                'spent_on' => $expense->spent_on?->toDateString(),
                'notes' => $expense->notes,
                'status' => $expense->status,
                'has_receipt' => $expense->media_count > 0,
                'receipt_url' => $expense->getFirstMedia('receipt')?->getUrl(),
                'deletable' => DeletionTier::allows($actor, $organization, $expense),
            ]);

        return Inertia::render('organisation/expenses/index', [
            'expenses' => $expenses,
            'filters' => [
                'category' => $category,
                'status' => $status,
            ],
            'categories' => Expense::CATEGORIES,
            'statuses' => Expense::STATUSES,
            'approval_threshold' => $organization?->expenseApprovalThreshold(),
            'recurring' => $this->recurring(TenancyContext::organization()?->id),
            'budgets' => $service->budgetWatch((int) TenancyContext::organization()?->id),
            'targets' => $this->targets(),
        ]);
    }

    /**
     * Monthly cost templates for the recurring card, newest first.
     *
     * @return list<array{id: int, name: string, category: string, amount: string, currency: string, day_of_month: int, is_active: bool, last_generated_on: ?string, asset_name: ?string, expenseable_type: string, expenseable_id: int|null, unit_id: int|null, notes: ?string}>
     */
    private function recurring(?int $organizationId): array
    {
        return RecurringExpense::query()
            ->where('organization_id', $organizationId)
            ->with('expenseable')
            ->orderByDesc('id')
            ->get()
            ->map(fn (RecurringExpense $template): array => [
                'id' => $template->id,
                'name' => $template->name,
                'category' => $template->category,
                'amount' => $template->amount,
                'currency' => $template->currency,
                'day_of_month' => $template->day_of_month,
                'is_active' => $template->is_active,
                'last_generated_on' => $template->last_generated_on?->toDateString(),
                'notes' => $template->notes,
                'asset_name' => $template->expenseable?->name,
                'expenseable_type' => $template->expenseable_type === LandParcel::class ? 'land_parcel' : 'property',
                'expenseable_id' => $template->expenseable_id,
                'unit_id' => $template->unit_id,
            ])
            ->all();
    }

    public function create(ExpenseFormRequest $request): Response
    {
        return Inertia::render('organisation/expenses/form', [
            'expense' => null,
            'targets' => $this->targets(),
        ]);
    }

    public function store(StoreExpenseRequest $request, ExpenseService $service, StaffService $staff): RedirectResponse
    {
        $organization = TenancyContext::organization()->refresh();
        $actor = $request->user();
        $data = $request->validated();

        if (! $actor->hasSubPermission($organization, SubPermissionKey::ExpenseManage)) {
            $this->abortUnlessDelegated($actor, $organization, $staff, $service, $data);

            $threshold = $organization->expenseApprovalThreshold();
            $overThreshold = $threshold !== null
                && bccomp(number_format((float) $data['amount'], 2, '.', ''), $threshold, 2) === 1;
            $data['status'] = $overThreshold ? 'pending' : 'approved';
        }

        $expense = $service->create(
            $request->user(),
            TenancyContext::organization()?->id,
            $data,
        );

        $this->syncReceipt($request, $expense);

        Inertia::flash('toast', ['type' => 'success', 'message' => $expense->status === 'pending'
            ? 'Expense logged for approval.'
            : 'Expense recorded.']);

        // Record-only holders loop back into a blank form so a caretaker
        // can keep logging receipts; managers land on the index.
        if ($actor->hasSubPermission($organization, SubPermissionKey::ExpenseManage)) {
            return redirect()->route('tenant.expenses.index');
        }

        return redirect()->route('tenant.expenses.create');
    }

    public function edit(ExpenseFormRequest $request, Expense $expense): Response
    {
        abort_if($expense->organization_id !== TenancyContext::organization()?->id, 403);

        $receipt = $expense->getFirstMedia('receipt');

        return Inertia::render('organisation/expenses/form', [
            'expense' => [
                'id' => $expense->id,
                'expenseable_type' => str_contains($expense->expenseable_type, 'LandParcel') ? 'land_parcel' : 'property',
                'expenseable_id' => $expense->expenseable_id,
                'unit_id' => $expense->unit_id,
                'category' => $expense->category,
                'amount' => $expense->amount,
                'currency' => $expense->currency,
                'spent_on' => $expense->spent_on?->toDateString(),
                'notes' => $expense->notes,
                'receipt_name' => $receipt?->file_name,
                'receipt_url' => $receipt?->getUrl(),
            ],
            'targets' => $this->targets(),
        ]);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense, ExpenseService $service): RedirectResponse
    {
        abort_if($expense->organization_id !== TenancyContext::organization()?->id, 403);

        $expense = $service->update($expense, $request->user(), $request->validated());

        $this->syncReceipt($request, $expense);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense updated.']);

        return redirect()->route('tenant.expenses.index');
    }

    public function destroy(DestroyExpenseRequest $request, Expense $expense, ExpenseService $service): RedirectResponse
    {
        abort_if($expense->organization_id !== TenancyContext::organization()?->id, 403);

        abort_unless(DeletionTier::allows($request->user(), TenancyContext::organization(), $expense), 403);

        $service->softDelete($expense);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense removed.']);

        return redirect()->route('tenant.expenses.index');
    }

    /**
     * Releases one pending expense for payment. Idempotent: approving an
     * already-released row lands back on the same record.
     */
    public function approve(ApproveExpenseRequest $request, Expense $expense, ApproveExpense $approve): RedirectResponse
    {
        abort_if($expense->organization_id !== TenancyContext::organization()?->id, 403);

        $approve->handle($expense, $request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense approved.']);

        return back();
    }

    /**
     * Marks one approved expense paid.
     */
    public function pay(MarkExpensePaidRequest $request, Expense $expense, MarkExpensePaid $pay): RedirectResponse
    {
        abort_if($expense->organization_id !== TenancyContext::organization()?->id, 403);

        $pay->handle($expense, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense marked paid.']);

        return back();
    }

    /**
     * Sets the amount above which logged expenses wait for approval.
     * Null clears the threshold: everything releases on log, as before.
     */
    public function updateSettings(UpdateExpenseSettingsRequest $request): RedirectResponse
    {
        $organization = TenancyContext::organization()->refresh();

        $threshold = $request->validated()['approval_threshold'] ?? null;

        $organization->settings = [
            ...($organization->settings ?? []),
            'expense_approval_threshold' => $threshold === null
                ? null
                : number_format((float) $threshold, 2, '.', ''),
        ];
        $organization->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense settings updated.']);

        return back();
    }

    /**
     * Sets per-property monthly budgets for the overspend watch. Unknown
     * or foreign properties abort in validation; null clears a budget.
     */
    public function updateBudgets(UpdateExpenseBudgetsRequest $request): RedirectResponse
    {
        $organization = TenancyContext::organization()->refresh();

        $byId = Property::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', collect($request->budgets())->map(fn (array $row): int => $row['property_id'])->all())
            ->get()
            ->keyBy('id');

        foreach ($request->budgets() as $row) {
            $property = $byId->get($row['property_id']);

            if ($property === null) {
                continue;
            }

            $property->settings = [
                ...($property->settings ?? []),
                'monthly_budget' => $row['monthly_budget'],
            ];
            $property->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budgets updated.']);

        return back();
    }

    /**
     * Stores a monthly cost template. Creating it is the authorization:
     * generated rows post approved.
     */
    public function storeRecurring(StoreRecurringExpenseRequest $request, CreateRecurringExpense $create): RedirectResponse
    {
        $organization = TenancyContext::organization()->refresh();

        $create->handle($request->user(), $organization, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recurring expense added.']);

        return back();
    }

    /**
     * Edits or pauses a template. Pausing stops future rows; generated
     * history is untouched.
     */
    public function updateRecurring(UpdateRecurringExpenseRequest $request, RecurringExpense $template, UpdateRecurringExpense $update): RedirectResponse
    {
        abort_if($template->organization_id !== TenancyContext::organization()?->id, 403);

        $update->handle($request->user(), $template, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recurring expense updated.']);

        return back();
    }

    /**
     * Deletes a template after a password confirm. Generated rows are
     * independent records and stay on the books.
     */
    public function destroyRecurring(DestroyRecurringExpenseRequest $request, RecurringExpense $template, DeleteRecurringExpense $delete): RedirectResponse
    {
        abort_if($template->organization_id !== TenancyContext::organization()?->id, 403);

        $delete->handle($template);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recurring expense removed.']);

        return back();
    }

    /**
     * Narrow-grant holders log only inside their delegated assets. Managers
     * keep the org-wide flow unchanged.
     */
    private function abortUnlessDelegated(mixed $actor, mixed $organization, StaffService $staff, ExpenseService $service, array $data): void
    {
        $membership = $actor->membershipFor($organization);
        abort_unless($membership !== null, 422, 'No staff membership found.');

        ['asset' => $asset] = $service->resolveTarget($actor, $data + ['organization_id' => $organization->id]);

        $allowed = $asset instanceof LandParcel
            ? $staff->delegatedLandParcelIds($membership)
            : $staff->delegatedPropertyIds($membership);

        abort_unless(in_array((int) $asset->id, $allowed ?? [], true), 422, 'That asset is outside your delegated properties.');
    }

    /**
     * Attach or remove the receipt. singleFile() semantics mean a fresh
     * upload replaces the previous one.
     */
    private function syncReceipt(Request $request, Expense $expense): void
    {
        if ($request->boolean('remove_receipt')) {
            $expense->clearMediaCollection('receipt');

            return;
        }

        if ($request->hasFile('receipt')) {
            $expense->addMediaFromRequest('receipt')->toMediaCollection('receipt');
        }
    }

    /**
     * Asset dropdowns for the expense form: every property (with its units)
     * and every land parcel in the organization.
     *
     * @return array{properties: array<int, array{id: int, name: string, slug: string, units: array<int, array{id: int, name: string}>}>, land_parcels: array<int, array{id: int, name: string, slug: string}>}
     */
    private function targets(): array
    {
        $organizationId = TenancyContext::organization()?->id;

        return [
            'properties' => Property::query()
                ->where('organization_id', $organizationId)
                ->with('units:id,property_id,name')
                ->get(['id', 'name', 'slug'])
                ->map(fn (Property $property) => [
                    'id' => $property->id,
                    'name' => $property->name,
                    'slug' => $property->slug,
                    'units' => $property->units
                        ->map(fn ($unit) => ['id' => $unit->id, 'name' => $unit->name])
                        ->all(),
                ])
                ->all(),
            'land_parcels' => LandParcel::query()
                ->where('organization_id', $organizationId)
                ->get(['id', 'name', 'slug'])
                ->map(fn (LandParcel $parcel) => [
                    'id' => $parcel->id,
                    'name' => $parcel->name,
                    'slug' => $parcel->slug,
                ])
                ->all(),
        ];
    }
}
