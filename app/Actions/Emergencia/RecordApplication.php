<?php

namespace App\Actions\Emergencia;

use App\Models\AccountCharge;
use App\Models\EmergencyApplication;
use App\Models\InventoryItem;
use App\Models\User;
use App\Support\Money;

/**
 * A medication or supply applied to a patient (Emergencia or
 * Internamiento). From the catalog it discounts stock (never blocking) and
 * is charged to the account; one brought by the patient is only recorded.
 * The caller runs it inside its transaction.
 */
class RecordApplication
{
    /**
     * Several at once, in the caller's transaction.
     *
     * @param  array{emergency_id?: int, admission_id?: int}  $owner
     * @param  list<array{item: int|null, description: string|null, quantity: int, route: string|null}>  $entries
     * @return list<EmergencyApplication>
     */
    public function many(array $owner, int $accountId, User $user, string $kind, array $entries): array
    {
        return array_map(
            fn (array $e): EmergencyApplication => $this->handle($owner, $accountId, $user, $kind, $e['item'], $e['description'], $e['quantity'], $e['route']),
            $entries,
        );
    }

    /**
     * The message for the person who applied them.
     *
     * @param  list<EmergencyApplication>  $applications
     */
    public static function message(array $applications, string $kind): string
    {
        if (count($applications) === 1) {
            $a = $applications[0];

            return $a->brought_by_patient
                ? "{$a->description} registrado (traído por el paciente, sin cargo)."
                : "{$a->description} × {$a->quantity} aplicado y cargado a la cuenta.";
        }

        $noun = $kind === 'medicamento' ? 'medicamentos aplicados' : 'insumos registrados';
        $total = array_sum(array_map(fn (EmergencyApplication $a): int => (int) $a->total, $applications));

        return count($applications)." {$noun} y cargados a la cuenta: ".Money::format($total).'.';
    }

    /** @param array{emergency_id?: int, admission_id?: int} $owner */
    public function handle(array $owner, int $accountId, User $user, string $kind, ?int $itemId, ?string $description, int $quantity, ?string $route): EmergencyApplication
    {
        if ($itemId === null) {
            return EmergencyApplication::create([
                ...$owner,
                'kind' => $kind,
                'description' => trim((string) $description),
                'quantity' => $quantity,
                'route' => $route,
                'brought_by_patient' => true,
                'applied_at' => now(),
                'applied_by' => $user->id,
            ]);
        }

        $item = InventoryItem::whereKey($itemId)->lockForUpdate()->firstOrFail();
        $item->decrement('stock', $quantity);
        $total = $item->price * $quantity;

        $application = EmergencyApplication::create([
            ...$owner,
            'kind' => $kind,
            'inventory_item_id' => $item->id,
            'description' => $item->name,
            'quantity' => $quantity,
            'route' => $route,
            'unit_price' => $item->price,
            'total' => $total,
            'stock_left' => $item->stock,
            'applied_at' => now(),
            'applied_by' => $user->id,
        ]);

        AccountCharge::create([
            'account_id' => $accountId,
            'created_by' => $user->id,
            'type' => $kind,
            'description' => $item->name,
            'quantity' => $quantity,
            'unit_price' => $item->price,
            'total' => $total,
            'source_type' => EmergencyApplication::class,
            'source_id' => $application->id,
        ]);

        return $application;
    }
}
