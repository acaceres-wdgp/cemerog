<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Accounts\AccountHolds;
use App\Actions\Accounts\AdminCloseAccount;
use App\Actions\Results\GenerateResultAccessCode;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\User;
use App\Support\InvoicePresenter;
use App\Support\ResultAccessPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Facturación: accounts to invoice, accounts still in care and invoices */
class CajaController extends Controller
{
    public function index(Request $request, InvoicePresenter $presenter, AccountHolds $holds): Response
    {
        /** @var User $user */
        $user = $request->user();

        $pending = Account::with(['patient', 'charges.doctor'])
            ->where('status', 'pendiente_facturar')
            ->orderBy('service_date')
            ->orderBy('id')
            ->get();

        $inCare = Account::with(['patient', 'charges.doctor'])
            ->where('status', 'abierta')
            ->orderBy('opened_at')
            ->get();

        $invoices = Invoice::with('patient')
            ->where(fn ($q) => $q->whereDate('issued_at', today())->orWhere('status', 'pendiente'))
            ->orderByDesc('issued_at')
            ->limit(50)
            ->get();

        $selectedId = $request->integer('factura');
        $selected = $selectedId ? Invoice::find($selectedId) : null;

        return Inertia::render('caja/index', [
            'pending_accounts' => $pending->map(fn (Account $a) => $presenter->account($a))->all(),
            // Why each one is still open; with nothing pending caja sends it to billing
            'accounts_in_care' => $inCare->map(function (Account $a) use ($presenter, $holds): array {
                $reasons = $holds->reasons($a);

                return [
                    ...$presenter->account($a),
                    'open_reasons' => $reasons,
                    'can_close' => $reasons === [],
                    // Stuck on an earlier day: an administrator closes it by hand
                    'admin_closable' => $reasons !== [] && AdminCloseAccount::closable($a),
                ];
            })->all(),
            'invoices' => $invoices->map(fn (Invoice $i) => $presenter->summary($i))->all(),
            'selected_invoice' => $selected ? [
                ...$presenter->detail($selected),
                // «Código de resultados»: only accounts with lab or imaging
                'results' => GenerateResultAccessCode::accountHasResults($selected->account) ? [
                    'code' => ResultAccessPresenter::forAccount($selected->account),
                ] : null,
            ] : null,
            'can_void' => $user->hasRole('administrador'),
            'can_close_accounts' => $user->can(AdminCloseAccount::PERMISSION),
        ]);
    }
}
