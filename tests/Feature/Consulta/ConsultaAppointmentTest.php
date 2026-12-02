<?php

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', 'America/Santo_Domingo'));
    $this->user = User::factory()->create();
    $this->user->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'name' => 'Dr. Franklin Rodríguez',
        'specialty_id' => Specialty::factory()->create()->id,
        'user_id' => $this->user->id,
        'is_active' => true,
    ]);
    $this->patient = Patient::factory()->create();
    $this->turn = Turn::factory()->create([
        'doctor_id' => $this->doctor->id, 'patient_id' => $this->patient->id, 'status' => 'en_consulta', 'arrived_at' => now(),
    ]);
});

function schedule($test, array $data = [])
{
    return $test->actingAs($test->user)->post("/consulta/turnos/{$test->turn->id}/cita", [
        'appointment_date' => '2026-12-09',
        'appointment_time' => '10:30',
        'type' => 'seguimiento',
        'notes' => 'Traer resultados de glucosa',
        ...$data,
    ]);
}

test('the doctor schedules an appointment for the patient being attended', function () {
    schedule($this)
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $appointment = Appointment::sole();
    expect($appointment->patient_id)->toBe($this->patient->id)
        ->and($appointment->doctor_id)->toBe($this->doctor->id)
        ->and($appointment->appointment_date->toDateString())->toBe('2026-12-09')
        ->and(substr((string) $appointment->appointment_time, 0, 5))->toBe('10:30')
        ->and($appointment->type)->toBe('seguimiento')
        ->and($appointment->status)->toBe('pendiente')
        ->and($appointment->notes)->toBe('Traer resultados de glucosa');

    // Still attending: the consultation goes on
    expect($this->turn->fresh()->status)->toBe('en_consulta');
});

test('the patient and the doctor come from the turn, never from the request', function () {
    $other = Doctor::factory()->create(['specialty_id' => $this->doctor->specialty_id]);

    schedule($this, ['patient_id' => Patient::factory()->create()->id, 'doctor_id' => $other->id])
        ->assertSessionHasNoErrors();

    expect(Appointment::sole()->patient_id)->toBe($this->patient->id)
        ->and(Appointment::sole()->doctor_id)->toBe($this->doctor->id);
});

test('consulta lists the patient\'s upcoming appointments', function () {
    $other = Doctor::factory()->create(['name' => 'Dra. Ana Guzmán', 'specialty_id' => $this->doctor->specialty_id]);
    Appointment::create(['patient_id' => $this->patient->id, 'doctor_id' => $other->id, 'appointment_date' => '2026-12-20', 'type' => 'consulta', 'status' => 'pendiente']);
    // Past, cancelled or of another patient: not listed
    Appointment::create(['patient_id' => $this->patient->id, 'doctor_id' => $other->id, 'appointment_date' => '2026-11-20', 'type' => 'consulta', 'status' => 'pendiente']);
    Appointment::create(['patient_id' => $this->patient->id, 'doctor_id' => $other->id, 'appointment_date' => '2026-12-21', 'type' => 'consulta', 'status' => 'cancelada']);
    Appointment::create(['patient_id' => Patient::factory()->create()->id, 'doctor_id' => $this->doctor->id, 'appointment_date' => '2026-12-10', 'type' => 'consulta', 'status' => 'pendiente']);
    schedule($this);

    $this->actingAs($this->user)
        ->get('/consulta')
        ->assertInertia(fn ($page) => $page
            ->has('upcoming_appointments', 2)
            ->where('upcoming_appointments.0.date', '09/12/2026')
            ->where('upcoming_appointments.0.time', '10:30')
            ->where('upcoming_appointments.0.doctor', 'Dr. Franklin Rodríguez')
            ->where('upcoming_appointments.0.type', 'Seguimiento')
            ->where('upcoming_appointments.1.date', '20/12/2026')
            ->where('upcoming_appointments.1.time', null)
            ->where('upcoming_appointments.1.doctor', 'Dra. Ana Guzmán')
        );
});

test('the date is required and not in the past; the time is optional', function () {
    schedule($this, ['appointment_date' => ''])->assertSessionHasErrors(['appointment_date']);
    schedule($this, ['appointment_date' => '2026-12-01'])->assertSessionHasErrors(['appointment_date']);
    schedule($this, ['appointment_time' => '25:00'])->assertSessionHasErrors(['appointment_time']);
    schedule($this, ['type' => 'otra'])->assertSessionHasErrors(['type']);
    expect(Appointment::count())->toBe(0);

    schedule($this, ['appointment_date' => '2026-12-02', 'appointment_time' => null])->assertSessionHasNoErrors();
    expect(Appointment::count())->toBe(1);
});

test('the patient is not booked twice with the same doctor the same day', function () {
    schedule($this)->assertSessionHasNoErrors();

    schedule($this, ['appointment_time' => '15:00'])
        ->assertSessionHasErrors(['appointment_date' => 'El paciente ya tiene una cita contigo ese día.']);
    expect(Appointment::count())->toBe(1);

    // A cancelled one does not count
    Appointment::sole()->update(['status' => 'cancelada']);
    schedule($this)->assertSessionHasNoErrors();
});

test('only the doctor of the turn, while the patient is in consultation', function () {
    $otherUser = User::factory()->create();
    $otherUser->assignRole('medico');
    Doctor::factory()->create(['user_id' => $otherUser->id, 'specialty_id' => $this->doctor->specialty_id, 'is_active' => true]);
    $this->actingAs($otherUser)->post("/consulta/turnos/{$this->turn->id}/cita", ['appointment_date' => '2026-12-09', 'type' => 'seguimiento'])->assertForbidden();

    $this->turn->update(['status' => 'atendido']);
    schedule($this)->assertForbidden();

    expect(Appointment::count())->toBe(0);
});
