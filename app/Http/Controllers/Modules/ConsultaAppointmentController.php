<?php

namespace App\Http\Controllers\Modules;

use App\Actions\CreateAppointment;
use App\Http\Controllers\Controller;
use App\Http\Requests\ScheduleFromConsultaRequest;
use App\Models\Appointment;
use App\Models\Turn;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;

/**
 * «Agendar cita» from consulta: the next appointment of the patient being
 * attended, with the same doctor. It is booked as from Citas (pendiente) and
 * the consultation goes on.
 */
class ConsultaAppointmentController extends Controller
{
    public function store(ScheduleFromConsultaRequest $request, Turn $turn, CreateAppointment $action): RedirectResponse
    {
        $data = $request->validated();

        $taken = Appointment::where('patient_id', $turn->patient_id)
            ->where('doctor_id', $turn->doctor_id)
            ->whereDate('appointment_date', $data['appointment_date'])
            ->whereIn('status', ['pendiente', 'confirmada'])
            ->exists();
        if ($taken) {
            return back()->withErrors(['appointment_date' => 'El paciente ya tiene una cita contigo ese día.']);
        }

        // patient_id and doctor_id are always taken from the turn
        $action->handle([...$data, 'patient_id' => $turn->patient_id, 'doctor_id' => $turn->doctor_id]);

        $date = Carbon::parse($data['appointment_date'])->locale('es')->isoFormat('dddd D [de] MMMM');
        $time = ($data['appointment_time'] ?? null) ? " a las {$data['appointment_time']}" : '';
        Toast::success("Cita agendada para el {$date}{$time}.");

        return back();
    }
}
