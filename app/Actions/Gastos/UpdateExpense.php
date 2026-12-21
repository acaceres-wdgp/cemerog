<?php

namespace App\Actions\Gastos;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Fixes what was written of an expense. Its payment method stays, and so
 * does the amount of cash (it already left the register): to change them,
 * void it and record it again. The administrator also fixes the amount and
 * date of the rest.
 */
class UpdateExpense
{
    /** @param array<string, mixed> $data validated by ExpenseRequest */
    public function handle(Expense $expense, User $user, array $data): Expense
    {
        if ($expense->voided_at !== null) {
            throw ValidationException::withMessages(['expense' => 'Este gasto está anulado: no se puede editar.']);
        }

        $supplierId = $data['supplier_id'] ?? null;
        $expense->fill([
            'expense_category_id' => $data['expense_category_id'],
            'description' => $data['description'],
            'supplier_id' => $supplierId,
            'payee' => $supplierId !== null ? null : ($data['payee'] ?? null),
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
        ]);
        if ($expense->amountEditableBy($user)) {
            $expense->fill([
                'amount' => (int) ($data['amount'] ?? $expense->amount),
                'spent_on' => $data['spent_on'] ?? $expense->spent_on,
            ]);
        }
        $expense->save();

        return $expense;
    }
}
