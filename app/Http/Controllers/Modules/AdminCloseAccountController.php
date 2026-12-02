<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Accounts\AdminCloseAccount;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Caja › «En atención» › «Cerrar cuenta»: administrators, or whoever was given the permission */
class AdminCloseAccountController extends Controller
{
    public function store(Request $request, Account $account, AdminCloseAccount $close): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can(AdminCloseAccount::PERMISSION), 403);

        $data = $request->validate([
            'action' => ['required', Rule::in(AdminCloseAccount::ACTIONS)],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'action.required' => 'Elige qué hacer con la cuenta.',
            'action.in' => 'Elige qué hacer con la cuenta.',
            'reason.required' => 'Indica el motivo.',
            'reason.max' => 'El motivo no puede pasar de 255 caracteres.',
        ]);

        $close->handle($account, $data['action'], trim($data['reason']), $user);

        $account->fresh()?->status === 'pendiente_facturar'
            ? Toast::success('Cuenta cerrada y pasada a facturar.')
            : Toast::success('Cuenta anulada.');

        return back();
    }
}
