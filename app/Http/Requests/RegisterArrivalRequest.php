<?php

namespace App\Http\Requests;

use App\Models\Doctor;
use App\Rules\DocumentNumberFormat;
use App\Rules\DominicanPhone;
use App\Rules\UniqueDocumentNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterArrivalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('module.registro.access');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('walk_in_name'))) {
            $this->merge(['walk_in_name' => trim($this->input('walk_in_name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $patientId = $this->input('patient_id');

        if ($this->boolean('walk_in')) {
            return $this->walkInRules();
        }

        return [
            // ── Patient identity ──────────────────────────────────────────────
            'patient_id' => ['nullable', 'integer', 'exists:patients,id'],

            // ── Patient fields (required only when patient_id is absent) ──────
            'document_type' => ['required_without:patient_id', 'nullable', 'string', Rule::in(['cedula', 'pasaporte', 'cedula_extranjera', 'no_tiene'])],
            'document_number' => [
                'required_unless:document_type,no_tiene',
                'nullable', 'string', 'max:50',
                new UniqueDocumentNumber(ignoreId: $patientId, type: $this->input('document_type', 'cedula')),
                new DocumentNumberFormat($this->input('document_type', 'cedula')),
            ],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'first_names' => ['required_without:patient_id', 'nullable', 'string', 'max:100'],
            'last_names' => ['required_without:patient_id', 'nullable', 'string', 'max:100'],
            'birth_date' => ['required_without:patient_id', 'nullable', 'date', 'before:today'],
            'sex' => ['required_without:patient_id', 'nullable', 'string', Rule::in(['M', 'F'])],
            'phone' => ['required_without:patient_id', 'nullable', 'string', 'max:20', new DominicanPhone],
            'address' => ['nullable', 'string', 'max:255'],
            'blood_type' => ['nullable', 'string', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'allergies' => ['nullable', 'string'],
            'emergency_contact_name' => ['nullable', 'string', 'max:100'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20', new DominicanPhone],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:20480'],

            // ── Attention fields ───────────────────────────────────────────────
            'attention_type' => ['required', 'string', Rule::in(['consulta', 'analisis', 'emergencia'])],
            'doctor_id' => [
                'required_if:attention_type,consulta,emergencia', 'nullable', 'integer', 'exists:doctors,id',
                // A consultation charges the doctor's price: never register one at RD$0
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->input('attention_type') !== 'consulta') {
                        return;
                    }
                    $doctor = Doctor::find($value);
                    if ($doctor !== null && $doctor->consultation_price <= 0) {
                        $fail("{$doctor->name} no tiene precio de consulta. Pide a Administración que lo configure en Doctores antes de registrar la llegada.");
                    }
                },
            ],
            'notes' => ['required_if:attention_type,emergencia', 'nullable', 'string', 'max:1000'],
            'cubicle_id' => ['required_if:attention_type,emergencia', 'nullable', 'integer', 'exists:emergency_cubicles,id'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],

            ...$this->studyRules(),
        ];
    }

    /**
     * Someone from outside only for analyses or imaging: name, age and sex.
     *
     * @return array<string, mixed>
     */
    private function walkInRules(): array
    {
        return [
            'walk_in' => [function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->input('attention_type') !== 'analisis') {
                    $fail('Sin registro solo se atiende «Solo análisis».');
                }
            }],
            'walk_in_name' => ['required', 'string', 'max:100'],
            'walk_in_age' => ['required', 'integer', 'min:0', 'max:120'],
            'sex' => ['required', 'string', Rule::in(['M', 'F'])],
            'attention_type' => ['required', 'string', Rule::in(['consulta', 'analisis', 'emergencia'])],
            ...$this->studyRules(),
        ];
    }

    /**
     * Only analyses or imaging (walk-in orders, no consulta)
     *
     * @return array<string, mixed>
     */
    private function studyRules(): array
    {
        return [
            'lab_test_ids' => [
                Rule::requiredIf(fn (): bool => $this->input('attention_type') === 'analisis'
                    && empty($this->input('imaging_study_ids'))),
                'array',
            ],
            'lab_test_ids.*' => ['integer', 'distinct', Rule::exists('lab_tests', 'id')->where('is_active', true)],
            'imaging_study_ids' => ['nullable', 'array'],
            'imaging_study_ids.*' => ['integer', 'distinct', Rule::exists('imaging_studies', 'id')->where('is_active', true)],
            'external_doctor' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'walk_in_name.required' => 'Escribe el nombre.',
            'walk_in_age.required' => 'Escribe la edad.',
            'walk_in_age.max' => 'La edad no puede pasar de 120 años.',
            'sex.required' => 'Elige el sexo.',
            'doctor_id.required_if' => 'Elige el médico que atiende.',
            'notes.required_if' => 'Indica el motivo de la emergencia.',
            'cubicle_id.required_if' => 'Elige un cubículo libre.',
            'lab_test_ids.required' => 'Selecciona al menos un estudio.',
            'lab_test_ids.*.exists' => 'El análisis seleccionado no está disponible.',
            'imaging_study_ids.*.exists' => 'El estudio de imagen seleccionado no está disponible.',
        ];
    }
}
