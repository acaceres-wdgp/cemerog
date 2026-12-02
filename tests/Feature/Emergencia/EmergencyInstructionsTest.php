<?php

use App\Actions\Emergencia\AdmitToEmergency;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Doctor;
use App\Models\EmergencyCubicle;
use App\Models\EmergencyInstruction;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\User;

beforeEach(function () {
    $this->medico = User::factory()->create(['name' => 'Dra. Patricia Inoa']);
    $this->medico->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'user_id' => $this->medico->id,
        'specialty_id' => Specialty::factory()->create()->id,
        'is_active' => true,
    ]);
    $this->enfermera = User::factory()->create(['name' => 'Lic. Rosa']);
    $this->enfermera->assignRole('enfermeria');
    $this->emergency = app(AdmitToEmergency::class)->handle(
        Patient::factory()->create(), null, EmergencyCubicle::first()->id, $this->doctor->id, 'Dolor torácico', $this->medico,
    );
});

test('a doctor adds instructions in emergency; they are listed newest first', function () {
    $this->travel(-10)->minutes();
    $this->actingAs($this->medico)
        ->post("/emergencia/{$this->emergency->id}/instrucciones", ['text' => 'Canalizar vía periférica.'])
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');
    $this->travelBack();
    $this->actingAs($this->medico)
        ->post("/emergencia/{$this->emergency->id}/instrucciones", ['text' => "  EKG y troponina.\nRepetir en 3 h.  "]);

    expect(EmergencyInstruction::count())->toBe(2)
        ->and(EmergencyInstruction::latest('id')->first()->source)->toBe('emergencia');

    $this->actingAs($this->enfermera)
        ->get("/emergencia/{$this->emergency->id}")
        ->assertInertia(fn ($page) => $page
            ->has('instructions', 2)
            ->where('instructions.0.text', "EKG y troponina.\nRepetir en 3 h.")
            ->where('instructions.0.author', 'Dra. Patricia Inoa')
            ->where('instructions.1.text', 'Canalizar vía periférica.')
            // A nurse sees them but does not write them
            ->where('can_add_instructions', false)
        );
    $this->actingAs($this->medico)
        ->get("/emergencia/{$this->emergency->id}")
        ->assertInertia(fn ($page) => $page->where('can_add_instructions', true));
});

test('only a doctor writes instructions, with text, while the emergency is active', function () {
    $this->actingAs($this->enfermera)
        ->post("/emergencia/{$this->emergency->id}/instrucciones", ['text' => 'Algo'])
        ->assertForbidden();

    $this->actingAs($this->medico)
        ->post("/emergencia/{$this->emergency->id}/instrucciones", ['text' => '   '])
        ->assertSessionHasErrors(['text']);
    $this->actingAs($this->medico)
        ->post("/emergencia/{$this->emergency->id}/instrucciones", ['text' => str_repeat('a', 2001)])
        ->assertSessionHasErrors(['text']);

    $this->emergency->update(['status' => 'alta', 'discharged_at' => now()]);
    $this->actingAs($this->medico)
        ->post("/emergencia/{$this->emergency->id}/instrucciones", ['text' => 'Tarde'])
        ->assertSessionHasErrors(['text']);
    $this->actingAs($this->medico)
        ->get("/emergencia/{$this->emergency->id}")
        ->assertInertia(fn ($page) => $page->where('can_add_instructions', false));

    expect(EmergencyInstruction::count())->toBe(0);
});

test('the instructions can be reloaded alone, as the screen does every few seconds', function () {
    EmergencyInstruction::create(['emergency_id' => $this->emergency->id, 'text' => 'Oxígeno a 2 L', 'created_by' => $this->medico->id]);

    $version = app(HandleInertiaRequests::class)->version(request());
    $this->actingAs($this->enfermera)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'emergencia/show',
            'X-Inertia-Partial-Data' => 'instructions',
        ])
        ->get("/emergencia/{$this->emergency->id}")
        ->assertOk()
        ->assertJsonPath('props.instructions.0.text', 'Oxígeno a 2 L')
        ->assertJsonMissingPath('props.vitals');
});
