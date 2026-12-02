<?php

use App\Models\Account;
use App\Models\AccountCharge;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Turn;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->user->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'specialty_id' => Specialty::factory()->create()->id,
        'user_id' => $this->user->id,
        'is_active' => true,
        'consultation_price' => 200000,
        'consultation_fee' => 30000,
    ]);
});

function newPatientData(array $overrides = []): array
{
    return [
        'document_type' => 'cedula',
        'document_number' => '402-1234567-8',
        'first_names' => 'Luisa',
        'last_names' => 'Almonte Peña',
        'birth_date' => '1990-04-12',
        'sex' => 'F',
        'phone' => '809-555-1234',
        'allergies' => 'Penicilina',
        'notes' => 'Dolor de cabeza',
        ...$overrides,
    ];
}

test('the doctor creates a new patient and starts the consultation right away', function () {
    $this->actingAs($this->user)
        ->post('/consulta/atender', newPatientData())
        ->assertSessionHasNoErrors()
        ->assertRedirect('/consulta');

    $patient = Patient::sole();
    expect($patient->full_name)->toBe('Luisa Almonte Peña')
        ->and($patient->document_number)->toBe('402-1234567-8')
        ->and($patient->allergies)->toBe('Penicilina');

    $turn = Turn::sole();
    expect($turn->patient_id)->toBe($patient->id)
        ->and($turn->doctor_id)->toBe($this->doctor->id)
        ->and($turn->status)->toBe('en_consulta')
        ->and($turn->notes)->toBe('Dolor de cabeza');

    // Charged like an arrival registered by reception
    $charge = AccountCharge::sole();
    expect($charge->type)->toBe('consulta')
        ->and($charge->turn_id)->toBe($turn->id)
        ->and($charge->total)->toBe(200000)
        ->and($charge->doctor_fee)->toBe(30000)
        ->and(Account::sole()->status)->toBe('abierta');

    $this->actingAs($this->user)
        ->get('/consulta')
        ->assertInertia(fn ($page) => $page
            ->has('turns_en_consulta', 1)
            ->where('turns_en_consulta.0.patient.full_name', 'Luisa Almonte Peña')
            // The reason given starts the note's «Motivo de consulta»
            ->where('turns_en_consulta.0.notes', 'Dolor de cabeza')
        );
});

test('the doctor attends an existing patient', function () {
    $patient = Patient::factory()->create();

    $this->actingAs($this->user)
        ->post('/consulta/atender', ['patient_id' => $patient->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/consulta');

    expect(Turn::sole()->status)->toBe('en_consulta')
        ->and(Turn::sole()->patient_id)->toBe($patient->id)
        ->and(Patient::count())->toBe(1)
        ->and(AccountCharge::count())->toBe(1);
});

test('a patient already waiting for this doctor is attended with that turn, not a new one', function () {
    $patient = Patient::factory()->create();
    $this->actingAs($this->user)->post('/consulta/atender', ['patient_id' => $patient->id]);
    Turn::sole()->update(['status' => 'espera']);

    $this->actingAs($this->user)
        ->post('/consulta/atender', ['patient_id' => $patient->id])
        ->assertSessionHasNoErrors();

    expect(Turn::count())->toBe(1)
        ->and(Turn::sole()->status)->toBe('en_consulta')
        // Not charged twice
        ->and(AccountCharge::count())->toBe(1);
});

test('with a patient in consultation the doctor first ends that attention', function () {
    $this->actingAs($this->user)->post('/consulta/atender', ['patient_id' => Patient::factory()->create()->id]);

    $this->actingAs($this->user)
        ->post('/consulta/atender', newPatientData())
        ->assertSessionHasErrors(['doctor_id']);

    expect(Turn::count())->toBe(1)
        ->and(Patient::count())->toBe(1);
});

test('a new patient needs the same data as in reception', function () {
    $this->actingAs($this->user)
        ->post('/consulta/atender', ['document_type' => 'cedula'])
        ->assertSessionHasErrors(['document_number', 'first_names', 'last_names', 'birth_date', 'sex', 'phone']);

    // A cédula already registered is not a new patient
    Patient::factory()->create(['document_type' => 'cedula', 'document_number' => '402-1234567-8']);
    $this->actingAs($this->user)
        ->post('/consulta/atender', newPatientData())
        ->assertSessionHasErrors(['document_number']);

    expect(Turn::count())->toBe(0);
});

test('only an active doctor attends from consulta, and searches patients there', function () {
    $secretaria = User::factory()->create();
    $secretaria->assignRole('secretaria');
    $this->actingAs($secretaria)->post('/consulta/atender', newPatientData())->assertForbidden();

    Patient::factory()->create(['first_names' => 'Marisol', 'last_names' => 'Hernández']);
    $this->actingAs($this->user)
        ->getJson('/consulta/pacientes/buscar?q=Marisol')
        ->assertOk()
        ->assertJsonPath('0.first_names', 'Marisol');
});
