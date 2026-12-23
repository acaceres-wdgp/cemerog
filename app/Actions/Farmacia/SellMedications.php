<?php

namespace App\Actions\Farmacia;

use App\Actions\Caja\CreateInvoice;
use App\Actions\Caja\RecordPayment;
use App\Actions\CreatePatient;
use App\Models\Account;
use App\Models\AccountCharge;
use App\Models\InventoryItem;
use App\Models\Receipt;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sells medicines at the counter and charges them right away in the
 * seller's own open shift: the stock goes down and the sale is a paid
 * invoice of the «Farmacia» area, to the buyer's name (or «Venta de
 * mostrador») as a person without registration. All or nothing.
 */
class SellMedications
{
    public const PERMISSION = 'farmacia.vender';

    public const COUNTER = 'Venta de mostrador';

    public function __construct(
        private readonly CreatePatient $createPatient,
        private readonly CreateInvoice $createInvoice,
        private readonly RecordPayment $recordPayment,
    ) {}

    /**
     * @param  list<array{id: int, quantity: int}>  $items
     * @param  list<array{method: string, amount: int, cash_received?: int|null, reference?: string|null}>  $payments
     */
    public function handle(User $user, ?string $buyer, array $items, array $payments): Receipt
    {
        return DB::transaction(function () use ($user, $buyer, $items, $payments): Receipt {
            $lines = [];
            foreach ($items as $i => $line) {
                $item = InventoryItem::whereKey($line['id'])->lockForUpdate()->firstOrFail();
                $quantity = (int) $line['quantity'];
                if ($item->kind !== 'medicamento' || ! $item->is_active) {
                    throw ValidationException::withMessages(["items.{$i}.id" => "{$item->name} no está a la venta."]);
                }
                if ($item->expires_on !== null && $item->expires_on->lt(today())) {
                    throw ValidationException::withMessages(["items.{$i}.id" => "{$item->name} está vencido: no se puede vender."]);
                }
                if ($item->price <= 0) {
                    throw ValidationException::withMessages(["items.{$i}.id" => "{$item->name} no tiene precio de venta: pídelo a Almacén."]);
                }
                if ($quantity > $item->stock) {
                    throw ValidationException::withMessages(["items.{$i}.quantity" => "Solo hay {$item->stock} de {$item->name}."]);
                }
                $lines[] = [$item, $quantity];
            }

            $total = array_sum(array_map(fn (array $l): int => $l[0]->price * $l[1], $lines));
            $paying = array_sum(array_map(fn (array $p): int => (int) $p['amount'], $payments));
            if ($paying !== $total) {
                throw ValidationException::withMessages(['payments' => 'Se cobra completo: el total es '.Money::format($total).'.']);
            }

            $person = $this->createPatient->handle([
                'is_walk_in' => true,
                'document_type' => 'no_tiene',
                'first_names' => $buyer !== null && trim($buyer) !== '' ? trim($buyer) : self::COUNTER,
                'last_names' => '',
            ]);
            // Its own account, closed right away
            $account = Account::create([
                'patient_id' => $person->id,
                'service_date' => today()->toDateString(),
                'status' => 'pendiente_facturar',
                'opened_at' => now(),
                'closed_at' => now(),
            ]);

            foreach ($lines as [$item, $quantity]) {
                $item->decrement('stock', $quantity);
                AccountCharge::create([
                    'account_id' => $account->id,
                    'created_by' => $user->id,
                    'type' => 'farmacia',
                    'description' => $item->presentation !== null && $item->presentation !== '' ? "{$item->name} · {$item->presentation}" : $item->name,
                    'quantity' => $quantity,
                    'unit_price' => $item->price,
                    'total' => $item->price * $quantity,
                    'source_type' => InventoryItem::class,
                    'source_id' => $item->id,
                ]);
            }

            $invoice = $this->createInvoice->handle($account, $user);

            /** @var Receipt $receipt the total is never zero */
            $receipt = $this->recordPayment->handle($invoice, $user, $payments);

            return $receipt;
        });
    }
}
