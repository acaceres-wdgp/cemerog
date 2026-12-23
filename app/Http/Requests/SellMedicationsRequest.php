<?php

namespace App\Http\Requests;

use App\Actions\Farmacia\SellMedications;
use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SellMedicationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(SellMedications::PERMISSION);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'buyer' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.id' => [
                'required', 'integer', 'distinct',
                Rule::exists('inventory_items', 'id')->where('kind', 'medicamento')->where('is_active', true),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'payments' => ['required', 'array', 'min:1', 'max:3'],
            'payments.*.method' => ['required', Rule::in(Payment::METHODS)],
            'payments.*.amount' => ['required', 'integer', 'min:0'],
            'payments.*.cash_received' => ['nullable', 'integer', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:60'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un medicamento.',
            'items.*.id.exists' => 'Ese producto no está a la venta.',
            'items.*.quantity.min' => 'La cantidad debe ser al menos 1.',
        ];
    }

    /** @return list<array{id: int, quantity: int}> */
    public function items(): array
    {
        return array_values(array_map(fn (array $i): array => ['id' => (int) $i['id'], 'quantity' => (int) $i['quantity']], $this->validated('items')));
    }

    /** @return list<array{method: string, amount: int, cash_received?: int|null, reference?: string|null}> */
    public function payments(): array
    {
        return array_values(array_map(fn (array $p): array => [
            'method' => (string) $p['method'],
            'amount' => (int) $p['amount'],
            'cash_received' => isset($p['cash_received']) ? (int) $p['cash_received'] : null,
            'reference' => $p['reference'] ?? null,
        ], $this->validated('payments')));
    }
}
