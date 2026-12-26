<?php

namespace App\Actions\Emergencia;

use App\Models\Account;
use App\Models\AccountCharge;
use App\Models\EmergencyApplication;
use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrects (quantity and route) or voids, with its reason, a medication or
 * supply applied by mistake, while its account is not invoiced. The
 * warehouse and the charge follow; a voided one stays listed, marked.
 */
class CorrectApplication
{
    /** Accounts whose charges can still change */
    public const EDITABLE_ACCOUNTS = ['abierta', 'pendiente_facturar'];

    public static function editable(EmergencyApplication $application, Account $account): bool
    {
        return ! $application->isVoided() && in_array($account->status, self::EDITABLE_ACCOUNTS, true);
    }

    public function update(EmergencyApplication $application, int $quantity, ?string $route): EmergencyApplication
    {
        return DB::transaction(function () use ($application, $quantity, $route): EmergencyApplication {
            $application = $this->lock($application);
            $item = $this->item($application);

            if ($item !== null) {
                $diff = $quantity - $application->quantity;
                $diff >= 0 ? $item->decrement('stock', $diff) : $item->increment('stock', -$diff);
            }

            $total = $item !== null ? $application->unit_price * $quantity : 0;
            $application->update([
                'quantity' => $quantity,
                // Supplies have no route
                'route' => $application->kind === 'medicamento' ? $route : null,
                'total' => $total,
                'stock_left' => $item !== null ? $item->stock : $application->stock_left,
            ]);
            $this->charge($application)?->update(['quantity' => $quantity, 'total' => $total]);

            return $application;
        });
    }

    public function void(EmergencyApplication $application, User $user, string $reason): EmergencyApplication
    {
        return DB::transaction(function () use ($application, $user, $reason): EmergencyApplication {
            $application = $this->lock($application);
            $this->item($application)?->increment('stock', $application->quantity);
            $this->charge($application)?->delete();

            $application->update([
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => trim($reason),
            ]);

            return $application;
        });
    }

    private function lock(EmergencyApplication $application): EmergencyApplication
    {
        $application = EmergencyApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();

        if ($application->isVoided()) {
            throw ValidationException::withMessages(['application' => 'Este artículo ya fue anulado.']);
        }
        if (! self::editable($application, $application->account())) {
            throw ValidationException::withMessages(['application' => 'La cuenta ya se facturó: este cargo no se puede modificar.']);
        }

        return $application;
    }

    /** The warehouse item, locked; null when brought by the patient */
    private function item(EmergencyApplication $application): ?InventoryItem
    {
        return $application->inventory_item_id === null
            ? null
            : InventoryItem::whereKey($application->inventory_item_id)->lockForUpdate()->first();
    }

    private function charge(EmergencyApplication $application): ?AccountCharge
    {
        return AccountCharge::where('source_type', EmergencyApplication::class)
            ->where('source_id', $application->id)
            ->first();
    }
}
