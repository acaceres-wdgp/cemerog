<?php

namespace App\Actions\Accounts;

use App\Models\Account;
use App\Models\Patient;
use Carbon\CarbonInterface;

class CloseDailyAccountIfDone
{
    public function __construct(private readonly AccountHolds $holds) {}

    /**
     * If nothing keeps the patient's account of the given day (today by
     * default) open, see AccountHolds, it goes to its terminal status:
     *   - pendiente_facturar  when the account still has charges
     *   - anulada             when the account is empty (all charges were removed)
     */
    public function handle(Patient $patient, ?CarbonInterface $day = null): void
    {
        $day ??= today();

        $account = Account::where('patient_id', $patient->id)
            ->whereDate('service_date', $day)
            ->where('status', 'abierta')
            ->first();

        if ($account !== null) {
            $this->close($account);
        }
    }

    /** @return bool whether the account was closed */
    public function close(Account $account): bool
    {
        if ($account->status !== 'abierta' || $this->holds->reasons($account) !== []) {
            return false;
        }

        $account->update([
            'status' => $account->charges()->exists() ? 'pendiente_facturar' : 'anulada',
            'closed_at' => now(),
        ]);

        return true;
    }
}
