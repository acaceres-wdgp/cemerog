<?php

use App\Actions\Emergencia\AdmitToEmergency;
use App\Models\Account;
use App\Models\AccountCharge;
use App\Models\Doctor;
use App\Models\EmergencyCubicle;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Caja › «En atención»: why each account is still open, and the ones with
 * nothing pending go to billing.
 */
beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'America/Santo_Domingo'));
    $this->caja = User::factory()->create();
    $this->caja->assignRole('caja');
    $this->medico = User::factory()->create();
    $this->medico->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'name' => 'Dr. Franklin Rodríguez',
        'user_id' => $this->medico->id,
        'specialty_id' => Specialty::factory()->create()->id,
        'is_active' => true,
        'consultation_price' => 150000,
    ]);
    $this->patient = Patient::factory()->create();
});

afterEach(fn () => Carbon::setTestNow());

/** An open account of the day with a consultation charge and, optionally, its turn */
function openAccount($test, string $day, ?string $turnStatus = null): Account
{
    $account = Account::create(['patient_id' => $test->patient->id, 'service_date' => $day, 'status' => 'abierta', 'opened_at' => now()]);
    $turn = $turnStatus === null ? null : Turn::factory()->create([
        'doctor_id' => $test->doctor->id, 'patient_id' => $test->patient->id, 'status' => $turnStatus, 'arrived_at' => "{$day} 09:00",
    ]);
    AccountCharge::create([
        'account_id' => $account->id, 'doctor_id' => $test->doctor->id, 'created_by' => $test->medico->id, 'turn_id' => $turn?->id,
        'type' => 'consulta', 'description' => 'Consulta', 'quantity' => 1, 'unit_price' => 150000, 'total' => 150000,
    ]);

    return $account;
}

function inCare($test)
{
    return $test->actingAs($test->caja)->get('/facturacion')->assertOk();
}

test('an account held by a consultation without discharge says so', function () {
    openAccount($this, '2026-12-01', 'en_consulta');

    inCare($this)->assertInertia(fn ($page) => $page
        ->has('accounts_in_care', 1)
        ->where('accounts_in_care.0.open_reasons.0', 'Consulta sin alta: T-01 con Dr. Franklin Rodríguez. El médico debe darle de alta en Consulta.')
        ->where('accounts_in_care.0.can_close', false)
    );
});

test('an account held by a turn still waiting says so', function () {
    openAccount($this, '2026-12-02', 'espera');

    inCare($this)->assertInertia(fn ($page) => $page
        ->where('accounts_in_care.0.open_reasons.0', 'En espera sin atender: T-01 con Dr. Franklin Rodríguez.')
        ->where('accounts_in_care.0.can_close', false)
    );
});

test('an account of a patient in emergency says so', function () {
    $emergency = app(AdmitToEmergency::class)->handle(
        $this->patient, null, EmergencyCubicle::first()->id, $this->doctor->id, 'Dolor torácico', $this->medico,
    );

    inCare($this)->assertInertia(fn ($page) => $page
        ->where('accounts_in_care.0.open_reasons.0', "En emergencia ({$emergency->number}). Se factura al darle de alta en Emergencia.")
        ->where('accounts_in_care.0.can_close', false)
    );
});

test('an account with nothing pending goes to billing from caja', function () {
    $account = openAccount($this, '2026-12-01', 'atendido');

    inCare($this)->assertInertia(fn ($page) => $page
        ->where('accounts_in_care.0.open_reasons', [])
        ->where('accounts_in_care.0.can_close', true)
    );

    $this->actingAs($this->caja)
        ->post("/facturacion/cuentas/{$account->id}/cerrar")
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($account->fresh()->status)->toBe('pendiente_facturar');
    inCare($this)->assertInertia(fn ($page) => $page->has('accounts_in_care', 0)->has('pending_accounts', 1));
});

test('caja does not close an account that is still in care', function () {
    $account = openAccount($this, '2026-12-01', 'en_consulta');

    $this->actingAs($this->caja)
        ->post("/facturacion/cuentas/{$account->id}/cerrar")
        ->assertSessionHasErrors(['account']);

    expect($account->fresh()->status)->toBe('abierta');

    $medico = $this->medico;
    $this->actingAs($medico)->post("/facturacion/cuentas/{$account->id}/cerrar")->assertForbidden();
});

test('an empty account with nothing pending is voided, not billed', function () {
    $account = Account::create(['patient_id' => $this->patient->id, 'service_date' => '2026-12-01', 'status' => 'abierta', 'opened_at' => now()]);

    $this->actingAs($this->caja)->post("/facturacion/cuentas/{$account->id}/cerrar")->assertSessionHasNoErrors();

    expect($account->fresh()->status)->toBe('anulada');
});

test('the nightly sweep closes what has nothing pending and lists what is held', function () {
    $done = openAccount($this, '2026-12-01', 'atendido');
    $held = openAccount($this, '2026-11-30', 'en_consulta');

    $this->artisan('cemerog:close-finished-accounts')
        ->expectsOutputToContain('Cuentas pasadas a facturar: 1')
        ->expectsOutputToContain('Consulta sin alta: T-01 con Dr. Franklin Rodríguez')
        ->assertSuccessful();

    expect($done->fresh()->status)->toBe('pendiente_facturar')
        ->and($held->fresh()->status)->toBe('abierta');
});

test('an earlier day account is not held by today\'s attention of the same patient', function () {
    $old = openAccount($this, '2026-12-01', 'atendido');
    app(AdmitToEmergency::class)->handle(
        $this->patient, null, EmergencyCubicle::first()->id, $this->doctor->id, 'Dolor torácico', $this->medico,
    );

    $this->actingAs($this->caja)->post("/facturacion/cuentas/{$old->id}/cerrar")->assertSessionHasNoErrors();

    expect($old->fresh()->status)->toBe('pendiente_facturar');
});
