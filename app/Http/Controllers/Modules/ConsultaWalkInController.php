<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Consulta\StartWalkInConsultation;
use App\Http\Controllers\Controller;
use App\Http\Requests\StartWalkInConsultationRequest;
use App\Models\Patient;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/** Consulta › «Atender paciente»: the doctor attends without going through the queue */
class ConsultaWalkInController extends Controller
{
    public function store(StartWalkInConsultationRequest $request, StartWalkInConsultation $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $patient = isset($data['patient_id']) ? Patient::findOrFail($data['patient_id']) : null;
        $patientData = collect($data)->except(['patient_id', 'notes'])->filter(fn ($v) => $v !== null && $v !== '')->all();

        $turn = $action->handle($user, $patient, $patientData, $data['notes'] ?? null);

        Toast::success("Consulta iniciada con {$turn->patient->full_name} · {$turn->label()}.");

        return redirect()->route('consulta');
    }
}
