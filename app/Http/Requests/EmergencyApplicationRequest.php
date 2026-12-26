<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmergencyApplicationRequest extends FormRequest
{
    public const ROUTES = ['IV', 'IM', 'VO', 'SC', 'Tópica', 'Inhalada', 'Rectal', 'Sublingual'];

    public function authorize(): bool
    {
        // Also used by Internamiento (route {admission})
        return $this->user()->can($this->route('admission') !== null ? 'module.internamiento.access' : 'module.emergencia.access');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $kind = (string) $this->input('kind');
        $brought = $kind === 'medicamento' && $this->boolean('brought_by_patient');
        $inCatalog = Rule::exists('inventory_items', 'id')->where('kind', $kind)->where('is_active', true);

        // Several items of the warehouse at once, each with its quantity and route
        if ($this->has('items') && ! $brought) {
            return [
                'kind' => ['required', Rule::in(['medicamento', 'insumo'])],
                'items' => ['required', 'array', 'min:1', 'max:20'],
                'items.*.inventory_item_id' => ['required', 'integer', 'distinct', $inCatalog],
                'items.*.quantity' => ['required', 'integer', 'between:1,1000'],
                'items.*.route' => ['nullable', Rule::in(self::ROUTES)],
            ];
        }

        return [
            'kind' => ['required', Rule::in(['medicamento', 'insumo'])],
            'brought_by_patient' => ['sometimes', 'boolean'],
            'inventory_item_id' => [Rule::requiredIf(! $brought), 'nullable', 'integer', $inCatalog],
            'description' => [Rule::requiredIf($brought), 'nullable', 'string', 'max:150'],
            'quantity' => ['required', 'integer', 'between:1,1000'],
            'route' => ['nullable', Rule::in(self::ROUTES)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'inventory_item_id.required' => 'Elige el artículo del almacén.',
            'inventory_item_id.exists' => 'Ese artículo no está disponible en el catálogo.',
            'description.required' => 'Escribe el medicamento que trajo el paciente.',
            'quantity.between' => 'La cantidad debe ser al menos 1.',
            'items.required' => 'Elige al menos un artículo del almacén.',
            'items.*.inventory_item_id.exists' => 'Ese artículo no está disponible en el catálogo.',
            'items.*.inventory_item_id.distinct' => 'Ese artículo está repetido.',
            'items.*.quantity.between' => 'La cantidad debe ser al menos 1.',
        ];
    }

    /**
     * What to apply: the items of the warehouse, or the one brought by the
     * patient (item null, with its description).
     *
     * @return list<array{item: int|null, description: string|null, quantity: int, route: string|null}>
     */
    public function entries(): array
    {
        $data = $this->validated();
        $isMed = $data['kind'] === 'medicamento';
        $rows = $data['items'] ?? [[
            'inventory_item_id' => $isMed && $this->boolean('brought_by_patient') ? null : $data['inventory_item_id'],
            'quantity' => $data['quantity'],
            'route' => $data['route'] ?? null,
        ]];

        return array_values(array_map(fn (array $row): array => [
            'item' => $row['inventory_item_id'] !== null ? (int) $row['inventory_item_id'] : null,
            'description' => $row['inventory_item_id'] === null ? (string) $data['description'] : null,
            'quantity' => (int) $row['quantity'],
            // Supplies have no route
            'route' => $isMed ? ($row['route'] ?? null) : null,
        ], $rows));
    }
}
