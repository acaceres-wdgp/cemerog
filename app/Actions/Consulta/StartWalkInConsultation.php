<?php

namespace App\Actions\Consulta;

use App\Actions\Registro\RegisterArrival;
use App\Models\Patient;
use App\Models\Turn;
use App\Models\User;
use App\Support\OneAttentionAtATime;
use Illuminate\Support\Facades\DB;

/**
 * The doctor attends a patient straight from Consulta, without reception: an
 * existing patient or a new one gets a turn with this doctor, is charged like
 * any arrival and goes directly into consultation. A patient already waiting
 * for this doctor today is attended with that turn (no second charge).
 */
class StartWalkInConsultation
{
    public function __construct(private readonly RegisterArrival $registerArrival) {}

    /** @param  array<string, mixed>  $patientData  fields of a new patient */
    public function handle(User $doctorUser, ?Patient $patient, array $patientData, ?string $notes): Turn
    {
        $doctorId = (int) $doctorUser->doctor?->id;

        // One attention at a time: end the one in consultation first
        OneAttentionAtATime::ensureFree($doctorId, $doctorUser);

        return DB::transaction(function () use ($doctorId, $patient, $patientData, $notes): Turn {
            $waiting = $patient === null ? null : Turn::where('patient_id', $patient->id)
                ->where('doctor_id', $doctorId)
                ->whereDate('arrived_at', today())
                ->where('status', 'espera')
                ->first();

            $turn = $waiting ?? $this->registerArrival->handle($patient, $patientData, [
                'doctor_id' => $doctorId,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);
            $turn->update(['status' => 'en_consulta']);

            return $turn->load('patient');
        });
    }
}
