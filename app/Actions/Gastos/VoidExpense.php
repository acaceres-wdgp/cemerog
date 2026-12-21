<?php

namespace App\Actions\Gastos;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Voids an expense with its reason: it stays, marked, and stops counting.
 * Cash goes back to its shift (its withdrawal is removed) while that shift
 * is open; once counted and closed, the count is not changed.
 */
class VoidExpense
{
    public function handle(Expense $expense, User $user, string $reason): Expense
    {
        if ($expense->voided_at !== null) {
            throw ValidationException::withMessages(['expense' => 'Este gasto ya está anulado.']);
        }

        return DB::transaction(function () use ($expense, $user, $reason): Expense {
            $withdrawal = $expense->withdrawal;
            if ($withdrawal !== null) {
                if (! $withdrawal->shift->isOpen()) {
                    throw ValidationException::withMessages(['expense' => 'El turno de caja de este gasto ya se cerró: no se puede anular.']);
                }
                $withdrawal->delete();
            }

            $expense->update([
                'cash_withdrawal_id' => null,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
            ]);

            return $expense;
        });
    }
}
