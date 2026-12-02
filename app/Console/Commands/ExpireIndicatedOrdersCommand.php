<?php

namespace App\Console\Commands;

use App\Models\ImagingOrder;
use App\Models\LabOrder;
use Illuminate\Console\Command;

/**
 * Studies «Indicados» from Consulta (or without consulta) that were never
 * billed because the patient did not do them expire after 30 days: they
 * leave the queues and stay in the history as «Vencida». Billed studies
 * (money involved) and those of Emergencia or Internamiento never expire.
 */
class ExpireIndicatedOrdersCommand extends Command
{
    public const DAYS = 30;

    public const REASON = 'El paciente no se realizó el estudio en 30 días.';

    protected $signature = 'cemerog:expire-indicated-orders';

    protected $description = 'Mark studies indicated more than 30 days ago and never billed as «vencida» (runs daily from the scheduler)';

    public function handle(): int
    {
        $before = now()->subDays(self::DAYS);
        $expire = ['status' => 'vencida', 'cancelled_at' => now(), 'cancel_reason' => self::REASON];

        $lab = LabOrder::where('status', 'ordenada')
            ->whereIn('origin', LabOrder::BILLED_FIRST_ORIGINS)
            ->where('ordered_at', '<', $before)
            ->update($expire);
        $imaging = ImagingOrder::where('status', 'ordenada')
            ->whereIn('origin', ImagingOrder::BILLED_FIRST_ORIGINS)
            ->where('ordered_at', '<', $before)
            ->update($expire);

        $this->info('Órdenes indicadas vencidas: '.($lab + $imaging).'.');

        return self::SUCCESS;
    }
}
