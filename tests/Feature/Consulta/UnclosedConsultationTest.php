<?php

use App\Models\Account;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * A doctor who forgot to discharge a patient: the next day the consultation
 * is still open, and with it the account of that day in Caja.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->user->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'specialty_id' => Specialty::factory()->create()->id,
        'user_id' => $this->user->id,
        'is_active' => true,
        'consultation_price' => 200000,
    ]);
    $this->patient = Patient::factory()->create(['first_names' => 'Rosa María', 'last_names' => 'Peña']);

    // Yesterday: attended and never discharged
    Carbon::setTestNow(Carbon::parse('2026-12-01 16:00', 'America/Santo_Domingo'));
    $this->actingAs($this->user)
        ->post('/consulta/atender', ['patient_id' => $this->patient->id])
        ->assertSessionHasNoErrors();
    $this->turn = Turn::sole();
    $this->account = Account::sole();

    Carbon::setTestNow(Carbon::parse('2026-12-02 09:00', 'America/Santo_Domingo'));
});

afterEach(fn () => Carbon::setTestNow());

test('consulta lists the consultations left open on earlier days', function () {
    $this->actingAs($this->user)
        ->get('/consulta')
        ->assertInertia(fn ($page) => $page
            ->has('turns_en_consulta', 0)
            ->has('unclosed_turns', 1)
            ->where('unclosed_turns.0.id', $this->turn->id)
            ->where('unclosed_turns.0.label', $this->turn->label())
            ->where('unclosed_turns.0.patient', 'Rosa María Peña')
            ->where('unclosed_turns.0.date', '01/12/2026')
        );

    // Another doctor's are not listed
    $other = User::factory()->create();
    $other->assignRole('medico');
    Doctor::factory()->create(['user_id' => $other->id, 'specialty_id' => $this->doctor->specialty_id, 'is_active' => true]);
    $this->actingAs($other)->get('/consulta')->assertInertia(fn ($page) => $page->has('unclosed_turns', 0));
});

test('discharging it closes the account of that day, so Caja can bill it', function () {
    expect($this->account->fresh()->status)->toBe('abierta');

    $this->actingAs($this->user)
        ->post("/consulta/turnos/{$this->turn->id}/alta", ['type' => 'recuperado', 'discharge_diagnosis' => 'Cefalea tensional'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/consulta');

    expect($this->turn->fresh()->status)->toBe('atendido')
        ->and($this->account->fresh()->status)->toBe('pendiente_facturar');
    $this->actingAs($this->user)->get('/consulta')->assertInertia(fn ($page) => $page->has('unclosed_turns', 0));
});

test('the doctor of the turn only, and only once', function () {
    $other = User::factory()->create();
    $other->assignRole('medico');
    Doctor::factory()->create(['user_id' => $other->id, 'specialty_id' => $this->doctor->specialty_id, 'is_active' => true]);
    $this->actingAs($other)
        ->post("/consulta/turnos/{$this->turn->id}/alta", ['type' => 'recuperado', 'discharge_diagnosis' => 'X'])
        ->assertForbidden();

    $this->turn->update(['status' => 'atendido']);
    $this->actingAs($this->user)
        ->post("/consulta/turnos/{$this->turn->id}/alta", ['type' => 'recuperado', 'discharge_diagnosis' => 'X'])
        ->assertForbidden();
});

test('it does not hold today\'s work: the doctor attends today as usual', function () {
    $this->actingAs($this->user)
        ->post('/consulta/atender', ['patient_id' => Patient::factory()->create()->id])
        ->assertSessionHasNoErrors();

    expect(Turn::where('status', 'en_consulta')->count())->toBe(2);
});
