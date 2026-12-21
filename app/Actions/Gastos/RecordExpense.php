<?php

namespace App\Actions\Gastos;

use App\Actions\Caja\RecordCashWithdrawal;
use App\Models\CashShift;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Records an expense. Cash comes out of the register now: it is dated
 * today (the server's) and is a withdrawal of the open shift of the user, so the cash
 * count includes it. Without «gastos.administrar» only that is allowed.
 */
class RecordExpense
{
    public const PERMISSION = 'gastos.administrar';

    public function __construct(private RecordCashWithdrawal $withdraw) {}

    /** @param array<string, mixed> $data validated by ExpenseRequest */
    public function handle(User $user, array $data): Expense
    {
        $cash = $data['payment_method'] === 'efectivo';

        if (! $cash && ! $user->can(self::PERMISSION)) {
            throw ValidationException::withMessages(['payment_method' => 'Solo puedes registrar gastos pagados con efectivo de tu caja.']);
        }

        return DB::transaction(function () use ($user, $data, $cash): Expense {
            $withdrawalId = null;
            if ($cash) {
                $shift = CashShift::current();
                if ($shift === null || ($shift->opened_by !== $user->id && ! $user->hasRole('administrador'))) {
                    throw ValidationException::withMessages(['payment_method' => 'No hay un turno de caja abierto para pagar en efectivo.']);
                }
                if ($shift->isPendingClose()) {
                    throw ValidationException::withMessages(['payment_method' => $shift->pendingCloseMessage(' antes de registrar gastos')]);
                }
                $category = ExpenseCategory::findOrFail($data['expense_category_id']);
                $reason = Str::limit("Gasto · {$category->name} · {$data['description']}", 255, '…');
                $withdrawalId = $this->withdraw->handle($shift, $user, (int) $data['amount'], $reason)->id;
            }

            return Expense::create([
                // Cash leaves the register now
                'spent_on' => $cash ? today()->toDateString() : $data['spent_on'],
                'expense_category_id' => $data['expense_category_id'],
                'description' => $data['description'],
                'amount' => (int) $data['amount'],
                'payment_method' => $data['payment_method'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'payee' => ($data['supplier_id'] ?? null) !== null ? null : ($data['payee'] ?? null),
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'cash_withdrawal_id' => $withdrawalId,
                'created_by' => $user->id,
            ]);
        });
    }
}
