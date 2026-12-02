<?php

namespace App\Console\Commands;

use App\Actions\Accounts\AccountHolds;
use App\Actions\Accounts\CloseDailyAccountIfDone;
use App\Models\Account;
use Illuminate\Console\Command;

class CloseFinishedAccountsCommand extends Command
{
    protected $signature = 'cemerog:close-finished-accounts';

    protected $description = 'Send to billing the open accounts with nothing pending, and list why the rest are still open (runs daily from the scheduler)';

    public function handle(AccountHolds $holds, CloseDailyAccountIfDone $close): int
    {
        $closed = 0;
        $held = [];

        Account::with('patient')->where('status', 'abierta')->orderBy('service_date')->orderBy('id')
            ->each(function (Account $account) use ($holds, $close, &$closed, &$held): void {
                if ($close->close($account)) {
                    $closed++;

                    return;
                }
                foreach ($holds->reasons($account) as $reason) {
                    $held[] = [$account->service_date->format('d/m/Y'), $account->patient->full_name, $reason];
                }
            });

        $this->info("Cuentas pasadas a facturar: {$closed}.");
        if ($held !== []) {
            $this->line('Siguen en atención:');
            $this->table(['Fecha', 'Paciente', 'Motivo'], $held);
        }

        return self::SUCCESS;
    }
}
