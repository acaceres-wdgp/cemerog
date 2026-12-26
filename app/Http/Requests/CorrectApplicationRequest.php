<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Corregir (cantidad y vía) or anular (motivo) an applied medication or supply */
class CorrectApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('module.emergencia.access');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->routeIs('emergencia.applications.void')) {
            return ['reason' => ['required', 'string', 'max:255']];
        }

        return [
            'quantity' => ['required', 'integer', 'between:1,1000'],
            'route' => ['nullable', Rule::in(EmergencyApplicationRequest::ROUTES)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Escribe el motivo de la anulación.',
            'quantity.between' => 'La cantidad debe ser al menos 1.',
        ];
    }
}
