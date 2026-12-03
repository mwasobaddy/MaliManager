<?php

declare(strict_types=1);

namespace App\Http\Controllers\Searcher;

use App\Actions\Payments\InitiateRentStk;
use App\Http\Controllers\Controller;
use App\Models\Lease;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Tenant-initiated rent STK. The lease is person-scoped, so a user can only
 * push a prompt for their own active tenancy.
 */
class RentPaymentController extends Controller
{
    public function store(Request $request, Lease $lease, InitiateRentStk $stk): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || $user->person_id === null, 403);
        abort_unless((int) $lease->person_id === (int) $user->person_id, 403);

        $phone = (string) ($lease->person?->phone ?? $user->phone ?? '');
        abort_if($phone === '', 422, 'Add a phone number to your profile before paying with M-Pesa.');

        $validated = $request->validate([
            'amount' => ['nullable', 'integer', 'min:1'],
        ]);

        $stk->handle(
            $lease,
            $user,
            $phone,
            isset($validated['amount']) ? (string) $validated['amount'] : null,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Check your phone and enter your M-Pesa PIN to complete the payment.',
        ]);

        return back();
    }
}
