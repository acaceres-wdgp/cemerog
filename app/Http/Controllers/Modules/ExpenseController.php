<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Gastos\RecordExpense;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequest;
use App\Models\User;
use App\Support\Money;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/** Caja › Gastos */
class ExpenseController extends Controller
{
    public function store(ExpenseRequest $request, RecordExpense $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $expense = $action->handle($user, $request->validated());

        Toast::success('Gasto de '.Money::format($expense->amount).' registrado.');

        return back();
    }
}
