<?php

use App\Models\Account;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Inicio: the summary of the day comes from the database (it showed fixed
 * sample numbers): attentions, waiting, billed, pending, the latest
 * attentions and today's appointments.
 */
beforeEach(function () {
    // Thursday 17/12/2026, 9:30 in Santo Domingo
    $this->travelTo(Carbon::parse('2026-12-17 09:30', 'America/Santo_Domingo'));
    $this->admin = User::factory()->create(['name' => 'Ana Rodríguez']);
    $this->admin->assignRole('administrador');
    $specialty = Specialty::factory()->create(['name' => 'Medicina general']);
    $this->doctor = Doctor::factory()->create(['name' => 'Dr. Pedro Guzmán', 'specialty_id' => $specialty->id, 'is_active' => true]);
    $this->other = Doctor::factory()->create(['name' => 'Dra. Sofía Castro', 'specialty_id' => $specialty->id, 'is_active' => true]);
});

function turnAt(Doctor $doctor, string $at, string $status, string $name = 'María García', ?string $notes = null): Turn
{
    [$first, $last] = explode(' ', $name, 2);
    static $n = 0;

    return Turn::factory()->create([
        'doctor_id' => $doctor->id,
        'patient_id' => Patient::factory()->create(['first_names' => $first, 'last_names' => $last])->id,
        'status' => $status,
        'arrived_at' => Carbon::parse($at, 'America/Santo_Domingo'),
        'turn_number' => ++$n,
        'notes' => $notes,
    ]);
}

function invoiceOn(string $at, int $total, int $paid, string $status = 'pendiente'): Invoice
{
    $patient = Patient::factory()->create();
    $account = Account::create(['patient_id' => $patient->id, 'service_date' => substr($at, 0, 10), 'status' => 'facturada', 'opened_at' => now()]);

    $invoice = Invoice::create([
        'number' => 'tmp-'.uniqid(), 'account_id' => $account->id, 'patient_id' => $patient->id, 'status' => $status,
        'subtotal' => $total, 'total' => $total, 'paid_amount' => $paid, 'issued_by' => User::first()->id,
        'issued_at' => Carbon::parse($at, 'America/Santo_Domingo'),
    ]);
    $invoice->update(['number' => Invoice::formatNumber($invoice->id)]);

    return $invoice;
}

test('the greeting and the date are the real ones', function () {
    $this->actingAs($this->admin)->get('/inicio')->assertInertia(fn ($page) => $page
        ->component('inicio/index')
        ->where('greeting', 'Buenos días, Ana')
        ->where('date_label', 'jueves, 17/12/2026')
    );

    $this->travelTo(Carbon::parse('2026-12-17 15:00', 'America/Santo_Domingo'));
    $this->actingAs($this->admin)->get('/inicio')->assertInertia(fn ($page) => $page->where('greeting', 'Buenas tardes, Ana'));

    $this->travelTo(Carbon::parse('2026-12-17 20:00', 'America/Santo_Domingo'));
    $this->actingAs($this->admin)->get('/inicio')->assertInertia(fn ($page) => $page->where('greeting', 'Buenas noches, Ana'));

    // A title is not a name
    $this->admin->update(['name' => 'Dra. Ana Rodríguez']);
    $this->actingAs($this->admin->fresh())->get('/inicio')->assertInertia(fn ($page) => $page->where('greeting', 'Buenas noches, Dra. Ana'));
});

test('the cards count today\'s attentions, the waiting and the money', function () {
    // Yesterday: 2 attentions, RD$1,000 billed
    turnAt($this->doctor, '2026-12-16 08:00', 'atendido');
    turnAt($this->doctor, '2026-12-16 09:00', 'atendido');
    invoiceOn('2026-12-16 10:00', 100000, 100000, 'pagada');
    // Today: 3 attentions (one no-show does not count), 1 waiting
    turnAt($this->doctor, '2026-12-17 07:30', 'atendido');
    turnAt($this->doctor, '2026-12-17 08:00', 'en_consulta');
    turnAt($this->other, '2026-12-17 08:30', 'espera');
    turnAt($this->other, '2026-12-17 06:00', 'no_asistio');
    // Today billed RD$1,500 (a voided one does not count); pending RD$700 + RD$300 from an older one
    invoiceOn('2026-12-17 08:00', 100000, 30000);
    invoiceOn('2026-12-17 08:10', 50000, 50000, 'pagada');
    invoiceOn('2026-12-17 08:20', 90000, 0, 'anulada');
    invoiceOn('2026-12-01 08:00', 40000, 10000);

    $this->actingAs($this->admin)->get('/inicio')->assertInertia(fn ($page) => $page
        ->where('stats.attentions', 3)
        ->where('stats.attentions_trend', 50)
        ->where('stats.waiting', 1)
        ->where('stats.billed', 150000)
        ->where('stats.billed_trend', 50)
        ->where('stats.pending', 100000)
    );
});

test('without data of yesterday there is no trend, and an empty day shows zeros', function () {
    $this->actingAs($this->admin)->get('/inicio')->assertInertia(fn ($page) => $page
        ->where('stats.attentions', 0)
        ->where('stats.attentions_trend', null)
        ->where('stats.waiting', 0)
        ->where('stats.billed', 0)
        ->where('stats.billed_trend', null)
        ->where('stats.pending', 0)
        ->has('latest_attentions', 0)
        ->has('appointments', 0)
    );
});

test('the latest attentions of today, newest first, at most five', function () {
    turnAt($this->doctor, '2026-12-16 09:00', 'atendido', 'Ayer Paciente');
    foreach (['07:00', '07:10', '07:20', '07:30', '07:40'] as $i => $time) {
        turnAt($this->doctor, "2026-12-17 {$time}", 'atendido', "Paciente Número{$i}");
    }
    turnAt($this->other, '2026-12-17 09:05', 'espera', 'Juan Pérez', 'Dolor de pecho');

    $this->actingAs($this->admin)->get('/inicio')->assertInertia(fn ($page) => $page
        ->has('latest_attentions', 5)
        ->where('latest_attentions.0.patient', 'Juan Pérez')
        ->where('latest_attentions.0.reason', 'Dolor de pecho')
        ->where('latest_attentions.0.doctor', 'Dra. Sofía Castro')
        ->where('latest_attentions.0.time', '9:05 AM')
        ->where('latest_attentions.0.status', 'espera')
        ->where('latest_attentions.4.patient', 'Paciente Número1')
    );
});

test('today\'s appointments in time order, without the cancelled ones', function () {
    $appointment = fn (string $time, string $status, string $name, ?Doctor $doctor = null) => Appointment::create([
        'patient_id' => Patient::factory()->create(['first_names' => $name, 'last_names' => 'Prueba'])->id,
        'doctor_id' => ($doctor ?? $this->doctor)->id, 'appointment_date' => '2026-12-17',
        'appointment_time' => $time, 'type' => 'consulta', 'status' => $status,
    ]);
    $appointment('11:00', 'confirmada', 'Luisa', $this->other);
    $appointment('10:00', 'pendiente', 'Ana');
    $appointment('10:30', 'cancelada', 'Pedro');

    $this->actingAs($this->admin)->get('/inicio')->assertInertia(fn ($page) => $page
        ->has('appointments', 2)
        ->where('appointments.0.patient', 'Ana Prueba')
        ->where('appointments.0.time', '10:00 AM')
        ->where('appointments.0.doctor', 'Dr. Pedro Guzmán')
        ->where('appointments.0.specialty', 'Medicina general')
        ->where('appointments.0.status', 'pendiente')
        ->where('appointments.1.status', 'confirmada')
    );
});

test('the money is only for whoever sees caja, and a doctor sees only their own day', function () {
    $medico = User::factory()->create(['name' => 'Pedro Guzmán']);
    $medico->assignRole('medico');
    $this->doctor->update(['user_id' => $medico->id]);
    turnAt($this->doctor, '2026-12-17 08:00', 'espera', 'Mío Paciente');
    turnAt($this->other, '2026-12-17 08:10', 'espera', 'Otro Paciente');
    invoiceOn('2026-12-17 08:00', 100000, 0);

    $this->actingAs($medico)->get('/inicio')->assertInertia(fn ($page) => $page
        ->where('stats.attentions', 1)
        ->where('stats.waiting', 1)
        ->where('stats.billed', null)
        ->where('stats.pending', null)
        ->has('latest_attentions', 1)
        ->where('latest_attentions.0.patient', 'Mío Paciente')
    );
});
