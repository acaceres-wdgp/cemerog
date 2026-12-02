<?php

namespace App\Http\Requests;

use App\Models\Turn;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/** «Agendar cita» from consulta: only the doctor of the turn, while the patient is in consultation */
class ScheduleFromConsultaRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        /** @var Turn|null $turn */
        $turn = $this->route('turn');

        return $user->doctor !== null && $turn !== null
            && $turn->doctor_id === $user->doctor->id
            && $turn->isInConsultationToday();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'appointment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->toDateString()],
            'appointment_time' => ['nullable', 'date_format:H:i'],
            'type' => ['required', 'in:consulta,seguimiento,primera_vez'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'appointment_date.required' => 'La fecha de la cita es obligatoria.',
            'appointment_date.date_format' => 'La fecha de la cita no es válida.',
            'appointment_date.after_or_equal' => 'La cita no puede ser en una fecha pasada.',
            'appointment_time.date_format' => 'La hora debe tener el formato HH:MM.',
            'type.required' => 'El tipo de cita es obligatorio.',
            'type.in' => 'El tipo de cita seleccionado no es válido.',
            'notes.max' => 'Las notas no pueden superar los 500 caracteres.',
        ];
    }
}
