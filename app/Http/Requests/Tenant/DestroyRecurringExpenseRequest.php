<?php

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Guards recurring-expense template deletion. The route gate
 * (expense.manage) authorizes; archiving is reversible from the trash,
 * so no password is asked; generated rows are independent records and stay put.
 */
class DestroyRecurringExpenseRequest extends FormRequest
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
        return [];
    }
}
