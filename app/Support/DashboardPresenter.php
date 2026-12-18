<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Emergency;
use App\Models\Invoice;
use App\Models\Turn;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Inicio: the summary of the day from the database. A doctor sees only their
 * own patients; the money only whoever works in caja or cuentas por cobrar.
 */
class DashboardPresenter
{
    private const LATEST = 5;

    /** Titles written before the name */
    private const TITLES = ['dr', 'dra', 'lic', 'licda', 'ing', 'sr', 'sra'];

    private const APPOINTMENTS = 6;

    public function __construct(private readonly User $user) {}

    /** «Buenos días, Ana» by the clinic's hour */
    public function greeting(): string
    {
        $hour = Carbon::now(ClinicTime::TIMEZONE)->hour;
        $salute = match (true) {
            $hour < 12 => 'Buenos días',
            $hour < 19 => 'Buenas tardes',
            default => 'Buenas noches',
        };

        // «Dr. Pedro Guzmán» → «Dr. Pedro»: the title alone is not a name
        $words = preg_split('/\s+/', trim($this->user->name)) ?: [''];
        $title = in_array(mb_strtolower(rtrim($words[0], '.')), self::TITLES, true);

        return $salute.', '.($title && isset($words[1]) ? $words[0].' '.$words[1] : $words[0]);
    }

    /** «jueves, 17/12/2026» */
    public function dateLabel(): string
    {
        $now = Carbon::now(ClinicTime::TIMEZONE)->locale('es');

        return $now->isoFormat('dddd').', '.$now->format('d/m/Y');
    }

    /** @return array<string, int|null> */
    public function stats(): array
    {
        $today = today();
        $yesterday = today()->subDay();
        $seesMoney = $this->user->canAny(['module.caja.access', 'module.cxc.access']);

        $attentions = $this->attentions($today);
        $billed = $seesMoney ? $this->billed($today) : null;

        return [
            'attentions' => $attentions,
            'attentions_trend' => $this->trend($attentions, $this->attentions($yesterday)),
            'waiting' => $this->turns($today)->where('status', 'espera')->count(),
            'billed' => $billed,
            'billed_trend' => $billed === null ? null : $this->trend($billed, $this->billed($yesterday)),
            // Balance of every invoice still unpaid, whatever its day
            'pending' => $seesMoney
                ? (int) Invoice::where('status', 'pendiente')->whereColumn('total', '>', 'paid_amount')->sum(DB::raw('total - paid_amount'))
                : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function latestAttentions(): array
    {
        return $this->turns(today())
            ->with(['patient', 'doctor'])
            ->whereHas('patient')
            ->orderByDesc('arrived_at')
            ->orderByDesc('id')
            ->limit(self::LATEST)
            ->get()
            ->map(fn (Turn $t): array => [
                'id' => $t->id,
                'label' => $t->label(),
                'patient' => $t->patient->full_name,
                'age' => $t->patient->age,
                'reason' => $t->notes,
                'doctor' => $t->doctor->name,
                'time' => ClinicTime::time($t->arrived_at),
                'status' => $t->status,
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    public function appointments(): array
    {
        return Appointment::with(['patient', 'doctor.specialty'])
            ->whereHas('patient')
            ->whereDate('appointment_date', today())
            ->where('status', '!=', 'cancelada')
            ->when($this->user->seesOnlyOwnSchedule(), fn (Builder $q) => $q->where('doctor_id', $this->user->ownScheduleDoctorId()))
            ->orderByRaw('appointment_time is null')
            ->orderBy('appointment_time')
            ->limit(self::APPOINTMENTS)
            ->get()
            ->map(fn (Appointment $a): array => [
                'id' => $a->id,
                'time' => $a->appointment_time
                    ? Carbon::createFromFormat('H:i', substr($a->appointment_time, 0, 5))->format('g:i A')
                    : null,
                'patient' => $a->patient->full_name,
                'doctor' => $a->doctor->name,
                'specialty' => $a->doctor->specialty->name,
                'status' => $a->status,
            ])
            ->values()
            ->all();
    }

    /**
     * Turns of the day (the doctor's own only, for a doctor)
     *
     * @return Builder<Turn>
     */
    private function turns(CarbonInterface $day): Builder
    {
        return Turn::query()
            ->whereDate('arrived_at', $day)
            ->when($this->user->seesOnlyOwnSchedule(), fn (Builder $q) => $q->where('doctor_id', $this->user->ownScheduleDoctorId()));
    }

    /**
     * Patients attended or in care that day: turns that were not a no-show,
     * plus emergencies admitted directly (one from a consulta is its turn)
     */
    private function attentions(CarbonInterface $day): int
    {
        $emergencies = Emergency::whereDate('arrived_at', $day)
            ->whereNull('turn_id')
            ->when($this->user->seesOnlyOwnSchedule(), fn (Builder $q) => $q->where('doctor_id', $this->user->ownScheduleDoctorId()))
            ->count();

        return $this->turns($day)->where('status', '!=', 'no_asistio')->count() + $emergencies;
    }

    /** Invoiced that day, voided ones aside (centavos) */
    private function billed(CarbonInterface $day): int
    {
        return (int) Invoice::whereDate('issued_at', $day)->where('status', '!=', 'anulada')->sum('total');
    }

    /** Whole percentage against the day before; null without a day before */
    private function trend(int $today, int $before): ?int
    {
        return $before === 0 ? null : (int) round(($today - $before) * 100 / $before);
    }
}
