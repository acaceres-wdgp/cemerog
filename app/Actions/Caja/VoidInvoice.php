<?php

namespace App\Actions\Caja;

use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\ResultAccessCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoidInvoice
{
    /**
     * Void an invoice with a reason. It stops counting anywhere and its
     * account goes back to pending billing, so it can be invoiced again;
     * a medicine sale is voided for good and its stock comes back.
     * An invoice with payments needs those payments refunded first.
     */
    public function handle(Invoice $invoice, User $user, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $user, $reason): Invoice {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($invoice->status === 'anulada') {
                throw ValidationException::withMessages(['invoice' => 'Esta factura ya está anulada.']);
            }

            if ($invoice->paid_amount > 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Esta factura tiene pagos. Anula los pagos antes de anular la factura.',
                ]);
            }

            $invoice->update([
                'status' => 'anulada',
                'voided_by' => $user->id,
                'voided_at' => now(),
                'void_reason' => trim($reason),
            ]);

            // A medicine sale is not billed again: its stock goes back
            $sold = $invoice->account->charges()->where('type', 'farmacia')->get();
            foreach ($sold as $charge) {
                InventoryItem::whereKey($charge->source_id)->increment('stock', $charge->quantity);
            }
            $invoice->account()->update(['status' => $sold->isNotEmpty() ? 'anulada' : 'pendiente_facturar']);

            // Its results code stops working: whoever kept the voided invoice
            // (e.g. one issued to the wrong patient) no longer sees the results.
            // Billing the account again gives a new code.
            ResultAccessCode::where('account_id', $invoice->account_id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return $invoice;
        });
    }
}
