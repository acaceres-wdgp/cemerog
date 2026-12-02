<?php

namespace App\Actions\Studies;

use App\Actions\Caja\CreateInvoice;
use App\Models\Account;
use App\Models\AccountCharge;
use App\Models\ImagingOrder;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Facturar» studies ordered from Consulta (or without consulta) before they
 * are done: an invoice with only those studies, apart from the account of
 * the day (the consultation is billed at its discharge). It carries the
 * results portal code and is paid in Caja. The orders become «facturada».
 */
class BillStudyOrders
{
    public function __construct(private readonly CreateInvoice $createInvoice) {}

    /**
     * @param  list<LabOrder>  $labOrders
     * @param  list<ImagingOrder>  $imagingOrders
     */
    public function handle(Patient $patient, array $labOrders, array $imagingOrders, User $user): Invoice
    {
        return DB::transaction(function () use ($patient, $labOrders, $imagingOrders, $user): Invoice {
            $labOrders = array_map(fn (LabOrder $o) => LabOrder::whereKey($o->id)->lockForUpdate()->firstOrFail(), $labOrders);
            $imagingOrders = array_map(fn (ImagingOrder $o) => ImagingOrder::whereKey($o->id)->lockForUpdate()->firstOrFail(), $imagingOrders);

            foreach ([...$labOrders, ...$imagingOrders] as $order) {
                if (! $order->needsBilling() || $order->patient_id !== $patient->id) {
                    throw ValidationException::withMessages(['order' => "La orden {$order->number} no está pendiente de facturar."]);
                }
            }

            // Its own account, closed right away: it never mixes with the day's
            $account = Account::create([
                'patient_id' => $patient->id,
                'service_date' => today()->toDateString(),
                'status' => 'pendiente_facturar',
                'opened_at' => now(),
                'closed_at' => now(),
            ]);

            foreach ($labOrders as $order) {
                foreach ($order->items as $item) {
                    /** @var LabOrderItem $item */
                    $charge = $this->charge($account, $user, $order->doctor_id, 'laboratorio', $item->name, $item->price, LabOrderItem::class, $item->id);
                    $item->update(['account_charge_id' => $charge->id]);
                }
                $order->update(['status' => 'facturada']);
            }
            foreach ($imagingOrders as $order) {
                $charge = $this->charge($account, $user, $order->doctor_id, 'imagen', $order->name, $order->price, ImagingOrder::class, $order->id);
                $order->update(['status' => 'facturada', 'account_charge_id' => $charge->id]);
            }

            return $this->createInvoice->handle($account, $user);
        });
    }

    private function charge(Account $account, User $user, ?int $doctorId, string $type, string $description, int $price, string $sourceType, int $sourceId): AccountCharge
    {
        return AccountCharge::create([
            'account_id' => $account->id,
            'doctor_id' => $doctorId,
            'created_by' => $user->id,
            'type' => $type,
            'description' => $description,
            'quantity' => 1,
            'unit_price' => $price,
            'total' => $price,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ]);
    }
}
