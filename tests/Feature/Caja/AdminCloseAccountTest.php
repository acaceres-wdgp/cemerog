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
use Illuminate\Support\Facades\Schema;

/**
 * Caja › «En atención»: an account of an earlier day stuck open (a turn
 * never called, a consultation never discharged) is closed by an
 * administrator, either to bill it or to void it, always with a reason.
 */
beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'America/Santo_Domingo'));
    $this->admin = User::factory()->create(['name' => 'Ana Admin']);
    $this->admin->assignRole('administrador');
    $this->caja = User::factory()->create();
    $this->caja->assignRole('caja');
    $this->medico = User::factory()->create();
    $this->medico->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'user_id' => $this->medico->id, 'specialty_id' => Specialty::factory()->create()->id, 'is_active' => true,
    ]);
    $this->patient = Patient::factory()->create();
});

afterEach(fn () => Carbon::setTestNow());

/** An open account of the day held by a turn in that status */
function stuckAccount($test, string $day, string $turnStatus): Account
{
    $account = Account::create(['patient_id' => $test->patient->id, 'service_date' => $day, 'status' => 'abierta', 'opened_at' => now()]);
    $turn = Turn::factory()->create([
        'doctor_id' => $test->doctor->id, 'patient_id' => $test->patient->id, 'status' => $turnStatus, 'arrived_at' => "{$day} 09:00",
    ]);
    AccountCharge::create([
        'account_id' => $account->id, 'doctor_id' => $test->doctor->id, 'created_by' => $test->medico->id, 'turn_id' => $turn->id,
        'type' => 'consulta', 'description' => 'Consulta', 'quantity' => 1, 'unit_price' => 400000, 'total' => 400000,
    ]);

    return $account;
}

function adminClose($test, Account $account, array $data, ?User $user = null)
{
    return $test->actingAs($user ?? $test->admin)->post("/facturacion/cuentas/{$account->id}/cierre-administrativo", $data);
}

test('caja tells the administrator which stuck accounts can be closed', function () {
    stuckAccount($this, '2026-11-03', 'espera');
    stuckAccount($this, '2026-12-02', 'espera');

    $this->actingAs($this->admin)->get('/facturacion')->assertInertia(fn ($page) => $page
        ->where('accounts_in_care.0.service_date', '03/11/2026')
        ->where('accounts_in_care.0.admin_closable', true)
        // Today's turn may still be called
        ->where('accounts_in_care.1.admin_closable', false)
    );
});

test('the patient was attended: the administrator sends it to billing', function () {
    $account = stuckAccount($this, '2026-11-03', 'en_consulta');

    adminClose($this, $account, ['action' => 'facturar', 'reason' => 'El médico olvidó darle de alta'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $account->refresh();
    expect($account->status)->toBe('pendiente_facturar')
        ->and($account->closed_by)->toBe($this->admin->id)
        ->and($account->close_reason)->toBe('El médico olvidó darle de alta')
        ->and(Turn::sole()->status)->toBe('atendido')
        ->and(AccountCharge::count())->toBe(1);
});

test('the service was not given: the administrator voids it', function () {
    $account = stuckAccount($this, '2026-11-03', 'espera');

    adminClose($this, $account, ['action' => 'anular', 'reason' => 'El paciente se fue sin ser atendido'])
        ->assertSessionHasNoErrors();

    $account->refresh();
    expect($account->status)->toBe('anulada')
        ->and($account->close_reason)->toBe('El paciente se fue sin ser atendido')
        ->and(Turn::sole()->status)->toBe('no_asistio');
    $this->actingAs($this->admin)->get('/facturacion')->assertInertia(fn ($page) => $page
        ->has('accounts_in_care', 0)->has('pending_accounts', 0));
});

test('it needs a reason and a valid action', function () {
    $account = stuckAccount($this, '2026-11-03', 'espera');

    adminClose($this, $account, ['action' => 'anular', 'reason' => ''])->assertSessionHasErrors(['reason']);
    adminClose($this, $account, ['action' => 'borrar', 'reason' => 'x x x'])->assertSessionHasErrors(['action']);

    expect($account->fresh()->status)->toBe('abierta');
});

test('only an administrator or whoever was given the permission', function () {
    $account = stuckAccount($this, '2026-11-03', 'espera');

    // Caja alone cannot, nor sees the button
    adminClose($this, $account, ['action' => 'anular', 'reason' => 'Se fue'], $this->caja)->assertForbidden();
    $this->actingAs($this->caja)->get('/facturacion')->assertInertia(fn ($page) => $page->where('can_close_accounts', false));
    expect($account->fresh()->status)->toBe('abierta');

    // The administrator gets it through the role
    expect($this->admin->can('caja.cerrar-cuentas'))->toBeTrue();
    $this->actingAs($this->admin)->get('/facturacion')->assertInertia(fn ($page) => $page->where('can_close_accounts', true));

    // A cashier given the permission in «Usuarios y roles» can
    $this->caja->givePermissionTo('caja.cerrar-cuentas');
    $this->actingAs($this->caja->fresh())->get('/facturacion')->assertInertia(fn ($page) => $page->where('can_close_accounts', true));
    adminClose($this, $account, ['action' => 'anular', 'reason' => 'Se fue sin ser atendido'], $this->caja->fresh())
        ->assertSessionHasNoErrors();
    expect($account->fresh()->status)->toBe('anulada')
        ->and($account->fresh()->closed_by)->toBe($this->caja->id);
});

test('the permission is offered in «Usuarios y roles»', function () {
    $this->actingAs($this->admin)->get('/admin/usuarios')->assertInertia(fn ($page) => $page
        ->where('available_permissions', fn ($permissions) => collect($permissions)->contains(
            fn ($p) => $p['name'] === 'caja.cerrar-cuentas' && $p['label'] === 'Cerrar y anular cuentas atascadas'
        ))
    );
});

test('not today\'s accounts, nor those of an emergency or a stay', function () {
    $today = stuckAccount($this, '2026-12-02', 'espera');
    adminClose($this, $today, ['action' => 'anular', 'reason' => 'Se fue'])->assertSessionHasErrors(['account']);

    Carbon::setTestNow(Carbon::parse('2026-11-30 10:00', 'America/Santo_Domingo'));
    $emergency = app(AdmitToEmergency::class)->handle(
        $this->patient, null, EmergencyCubicle::first()->id, $this->doctor->id, 'Dolor torácico', $this->medico,
    );
    Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'America/Santo_Domingo'));
    adminClose($this, $emergency->account, ['action' => 'facturar', 'reason' => 'Ya se fue'])->assertSessionHasErrors(['account']);

    expect($today->fresh()->status)->toBe('abierta')
        ->and($emergency->account->fresh()->status)->toBe('abierta');
});

test('the closing columns migration can be rolled back', function () {
    $path = 'database/migrations/2026_12_04_100000_add_admin_close_to_accounts.php';

    $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
    expect(Schema::hasColumns('accounts', ['closed_by', 'close_reason']))->toBeFalse();

    $this->artisan('migrate', ['--path' => $path, '--force' => true])->assertSuccessful();
    expect(Schema::hasColumns('accounts', ['closed_by', 'close_reason']))->toBeTrue();
});
