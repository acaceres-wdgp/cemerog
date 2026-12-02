<?php

namespace App\Actions\Accounts;

use App\Models\Account;
use App\Models\Admission;
use App\Models\Emergency;
use App\Models\Turn;

/**
 * Why an open account cannot go to billing yet: a turn of that day still
 * waiting or in consultation, or the emergency or stay it belongs to. No
 * reason means the attention is over and the account can be billed.
 */
class AccountHolds
{
    /** @return list<string> */
    public function reasons(Account $account): array
    {
        $reasons = [];

        $turns = Turn::with('doctor')
            ->where('patient_id', $account->patient_id)
            ->whereDate('arrived_at', $account->service_date)
            ->whereIn('status', ['espera', 'en_consulta'])
            ->orderBy('turn_order')
            ->get();
        foreach ($turns as $turn) {
            $reasons[] = $turn->status === 'en_consulta'
                ? "Consulta sin alta: {$turn->label()} con {$turn->doctor->name}. El médico debe darle de alta en Consulta."
                : "En espera sin atender: {$turn->label()} con {$turn->doctor->name}."
                    // Turns of earlier days never called become «No asistió» overnight
                    .($turn->arrived_at->isToday() ? '' : ' Se marca «No asistió» en el cierre de la noche.');
        }

        $emergency = Emergency::active()->where('account_id', $account->id)->first();
        if ($emergency !== null) {
            $reasons[] = "En emergencia ({$emergency->number}). Se factura al darle de alta en Emergencia.";
        }

        // The stay has one account for all its days (ADR-023)
        $admission = Admission::active()->where('account_id', $account->id)->first();
        if ($admission !== null) {
            $reasons[] = "Internado ({$admission->number}). Se factura al darle de alta en Internamiento.";
        }

        return $reasons;
    }
}
