<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Registro\RegisterArrival;
use App\Actions\ReorderTurn;
use App\Actions\Turns\MarkTurnNoShow;
use App\Exceptions\PatientHasOpenTurnException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTurnRequest;
use App\Http\Requests\UpdateTurnStatusRequest;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Turn;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TurnosController extends Controller
{
    /**
     * Assign a turn via RegisterArrival so the "open turn today" check is enforced
     * and all arrival logic lives in a single place.
     */
    public function store(StoreTurnRequest $request, RegisterArrival $registerArrival): RedirectResponse
    {
        $validated = $request->validated();

        // A non-admin doctor only assigns turns to themselves, and only from their own appointments
        /** @var User $user */
        $user = $request->user();
        if ($user->seesOnlyOwnSchedule()) {
            $ownDoctorId = $user->ownScheduleDoctorId();
            abort_if($ownDoctorId === 0, 403);

            $appointmentId = $validated['appointment_id'] ?? null;
            if ($appointmentId !== null) {
                $appointment = Appointment::findOrFail($appointmentId);
                abort_if($appointment->doctor_id !== $ownDoctorId, 403);
            }

            $validated['doctor_id'] = $ownDoctorId;
        }

        $patient = Patient::findOrFail($validated['patient_id']);

        try {
            $turn = $registerArrival->handle(
                $patient,
                [],   // no patient-data changes from this endpoint
                [
                    'doctor_id' => $validated['doctor_id'],
                    'appointment_id' => $validated['appointment_id'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]
            );
        } catch (PatientHasOpenTurnException $e) {
            return back()->withErrors(['open_turn' => $e->getMessage()]);
        }

        Toast::success('Turno asignado correctamente.');

        return redirect()->route('tablero');
    }

    public function updateStatus(UpdateTurnStatusRequest $request, Turn $turn): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->seesOnlyOwnSchedule() && $turn->doctor_id !== $user->ownScheduleDoctorId()) {
            abort(403);
        }

        $newStatus = $request->validated()['status'];

        if ($newStatus === 'no_asistio') {
            app(MarkTurnNoShow::class)->handle($turn);
        } else {
            $turn->update(['status' => $newStatus]);
        }

        Toast::success('Estado del turno actualizado.');

        return redirect()->route('tablero');
    }

    public function reorder(Request $request, Turn $turn, ReorderTurn $action): RedirectResponse
    {
        /** @var User $authUser */
        $authUser = $request->user();
        abort_unless($authUser->can('module.tablero.access'), 403);

        if ($authUser->seesOnlyOwnSchedule() && $turn->doctor_id !== $authUser->ownScheduleDoctorId()) {
            abort(403);
        }

        $request->validate(['direction' => 'required|in:up,down']);

        $action->handle($turn, (string) $request->input('direction'));

        return redirect()->route('tablero');
    }

    /**
     * Advance a waiting turn of the authenticated doctor's queue to "en_consulta":
     * the one the doctor picks (`turn_id`, any order; the rest keep their place)
     * or else the next one (lowest turn_order). Only available to users with a
     * linked doctor.
     */
    public function callNext(Request $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->doctor !== null, 403);

        $doctorId = $user->doctor->id;

        // Prevent calling the next patient if one is already in consultation
        $inConsulta = Turn::inConsultationFor($doctorId);

        // The turn picked was already called (e.g. from the Tablero): the page
        // just has to show it
        if ($inConsulta !== null && $inConsulta->id === $request->integer('turn_id')) {
            Toast::success("{$inConsulta->label()} ya fue llamado y está en consulta.");

            return back();
        }

        if ($inConsulta !== null) {
            return back()->withErrors([
                'queue' => "Ya tienes un paciente en consulta ({$inConsulta->label()}). Termina la consulta antes de llamar al siguiente.",
            ]);
        }

        if ($request->filled('turn_id')) {
            $next = Turn::where('id', $request->integer('turn_id'))
                ->where('doctor_id', $doctorId)
                ->where('status', 'espera')
                ->whereDate('arrived_at', today())
                ->first();

            if ($next === null) {
                return back()->withErrors(['queue' => 'Ese paciente ya no está en espera en tu cola.']);
            }
        } else {
            $next = Turn::nextWaitingFor($doctorId);

            if ($next === null) {
                return back()->withErrors(['queue' => 'No hay pacientes en espera.']);
            }
        }

        $next->update(['status' => 'en_consulta']);

        Toast::success('Paciente llamado.');

        return back();
    }
}
