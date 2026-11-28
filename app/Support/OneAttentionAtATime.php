<?php

namespace App\Support;

use App\Models\Doctor;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * A doctor attends one patient at a time: a doctor with a patient in
 * consultation ends that attention (discharge, emergency or admission) before
 * being given another one anywhere (Emergencia, Internamiento, Registro),
 * whoever registers it.
 */
class OneAttentionAtATime
{
    /** @throws ValidationException under `doctor_id`, the field every form shows */
    public static function ensureFree(int $doctorId, User $actor): void
    {
        $inConsultation = Turn::inConsultationFor($doctorId);
        if ($inConsultation === null) {
            return;
        }

        $message = $actor->doctor?->id === $doctorId
            ? "Tienes a {$inConsultation->label()} en consulta. Termina esa atención (alta, emergencia o ingreso) antes de empezar otra."
            : Doctor::findOrFail($doctorId)->name." tiene a {$inConsultation->label()} en consulta. Elige otro médico o espera a que termine esa atención.";

        throw ValidationException::withMessages(['doctor_id' => $message]);
    }
}
