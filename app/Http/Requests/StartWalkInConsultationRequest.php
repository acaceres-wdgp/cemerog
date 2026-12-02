<?php

namespace App\Http\Requests;

use App\Rules\DocumentNumberFormat;
use App\Rules\DominicanPhone;
use App\Rules\UniqueDocumentNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Consulta › «Atender paciente»: an existing patient (patient_id) or a new
 * one with the same data reception asks for, and the reason of the visit.
 */
class StartWalkInConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route already requires an active linked doctor (attend-patients)
        return $this->user()?->doctor !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = (string) $this->input('document_type', 'cedula');

        return [
            'patient_id' => ['nullable', 'integer', 'exists:patients,id'],
            'notes' => ['nullable', 'string', 'max:1000'],

            // A new patient: ignored when an existing one is picked
            'document_type' => ['exclude_with:patient_id', 'required', 'string', Rule::in(['cedula', 'pasaporte', 'cedula_extranjera', 'no_tiene'])],
            'document_number' => [
                'exclude_with:patient_id',
                'required_unless:document_type,no_tiene',
                'nullable', 'string', 'max:50',
                new UniqueDocumentNumber(type: $type),
                new DocumentNumberFormat($type),
            ],
            'first_names' => ['exclude_with:patient_id', 'required', 'string', 'max:100'],
            'last_names' => ['exclude_with:patient_id', 'required', 'string', 'max:100'],
            'birth_date' => ['exclude_with:patient_id', 'required', 'date', 'before:today'],
            'sex' => ['exclude_with:patient_id', 'required', 'string', Rule::in(['M', 'F'])],
            'phone' => ['exclude_with:patient_id', 'required', 'string', 'max:20', new DominicanPhone],
            'allergies' => ['exclude_with:patient_id', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'document_number.required_unless' => 'Indica el número de documento.',
            'first_names.required' => 'Indica los nombres.',
            'last_names.required' => 'Indica los apellidos.',
            'birth_date.required' => 'Indica la fecha de nacimiento.',
            'birth_date.before' => 'La fecha de nacimiento debe ser anterior a hoy.',
            'sex.required' => 'Indica el sexo.',
            'phone.required' => 'Indica el teléfono.',
        ];
    }
}
