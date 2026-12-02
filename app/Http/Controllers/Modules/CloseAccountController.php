<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Accounts\AccountHolds;
use App\Actions\Accounts\CloseDailyAccountIfDone;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * Caja › «En atención» › «Pasar a facturar»: an account left open with
 * nothing pending (the attention is over) goes to billing.
 */
class CloseAccountController extends Controller
{
    public function store(Account $account, AccountHolds $holds, CloseDailyAccountIfDone $close): RedirectResponse
    {
        $reasons = $holds->reasons($account);
        if ($account->status !== 'abierta' || $reasons !== []) {
            return back()->withErrors(['account' => $reasons[0] ?? 'Esta cuenta ya no está en atención.']);
        }

        $close->close($account);

        $account->fresh()?->status === 'anulada'
            ? Toast::success('La cuenta no tenía cargos y se anuló.')
            : Toast::success('Cuenta pasada a facturar.');

        return back();
    }
}
