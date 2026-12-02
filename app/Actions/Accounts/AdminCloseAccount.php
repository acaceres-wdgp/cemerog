<?php

namespace App\Actions\Accounts;

use App\Models\Account;
use App\Models\Admission;
use App\Models\Emergency;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An administrator (or whoever has the permission) closes an account of an earlier day left open by a turn
 * never called or a consultation never discharged:
 *   - facturar: the patient was attended; the turns end as attended and the
 *     account goes to billing
 *   - anular:   the service was not given; the turns end as «No asistió» and
 *     the account is voided
 * An emergency or a stay is closed by its own discharge, never here.
 */
class AdminCloseAccount
{
    public const ACTIONS = ['facturar', 'anular'];

    /** Administrators have it; «Usuarios y roles» gives it to anyone else */
    public const PERMISSION = 'caja.cerrar-cuentas';

    /** Whether the administrator can close it by hand */
    public static function closable(Account $account): bool
    {
        return $account->status === 'abierta'
            && $account->service_date->lt(today())
            && ! Emergency::active()->where('account_id', $account->id)->exists()
            && ! Admission::active()->where('account_id', $account->id)->exists();
    }

    public function handle(Account $account, string $action, string $reason, User $admin): void
    {
        if (! self::closable($account)) {
            throw ValidationException::withMessages([
                'account' => 'Solo se cierran a mano las cuentas de días anteriores que no son de una emergencia ni de un internamiento.',
            ]);
        }

        DB::transaction(function () use ($account, $action, $reason, $admin): void {
            Turn::where('patient_id', $account->patient_id)
                ->whereDate('arrived_at', $account->service_date)
                ->whereIn('status', ['espera', 'en_consulta'])
                ->update(['status' => $action === 'facturar' ? 'atendido' : 'no_asistio']);

            $account->update([
                'status' => $action === 'facturar' && $account->charges()->exists() ? 'pendiente_facturar' : 'anulada',
                'closed_at' => now(),
                'closed_by' => $admin->id,
                'close_reason' => $reason,
            ]);
        });
    }
}
