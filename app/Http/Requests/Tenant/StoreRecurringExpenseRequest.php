<?php

namespace App\Http\Requests\Tenant;

use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Guards recurring-expense template writes. The route gate
 * (expense.manage) authorizes; this form validates shape. Targets reuse
 * the expense resolver vocabulary: property or land parcel, optional
 * unit inside that property.
 */
class StoreRecurringExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expenseable_type' => ['required', 'string', Rule::in(['property', 'land_parcel'])],
            // Org scoping is enforced by the resolver (abort 422), mirroring expenses.
            'expenseable_id' => ['required', 'integer', 'min:1'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(Expense::CATEGORIES)],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'day_of_month' => ['required', 'integer', 'min:1', 'max:28'],
        ];
    }
}
