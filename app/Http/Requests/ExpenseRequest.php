<?php

namespace App\Http\Requests;

use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('module.gastos.access');
    }

    protected function prepareForValidation(): void
    {
        foreach (['description', 'payee', 'reference', 'note'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field)) === '' ? null : trim($this->input($field))]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->isMethod('put')) {
            // An edit keeps the payment method (void it and record it again)
            return [
                'spent_on' => ['nullable', 'date', 'before_or_equal:today'],
                'amount' => ['nullable', 'integer', 'min:1', 'max:100000000'],
                ...collect($this->common())->except(['spent_on', 'amount', 'payment_method'])->all(),
            ];
        }

        return $this->common();
    }

    /** @return array<string, mixed> */
    private function common(): array
    {
        return [
            // Cash leaves the register now: RecordExpense dates it today
            'spent_on' => ['required_unless:payment_method,efectivo', 'nullable', 'date', 'before_or_equal:today'],
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'description' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'payment_method' => ['required', Rule::in(array_keys(Expense::METHODS))],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'payee' => ['nullable', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'spent_on.before_or_equal' => 'La fecha no puede ser futura.',
            'expense_category_id.required' => 'Elige la categoría.',
            'description.required' => 'Escribe qué se pagó.',
            'amount.min' => 'El monto debe ser mayor que cero.',
            'payment_method.in' => 'Elige la forma de pago.',
        ];
    }
}
