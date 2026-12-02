<?php

use App\Models\Doctor;
use App\Models\ImagingStudy;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Turn;
use App\Models\User;
use Database\Seeders\ImagingCatalogSeeder;
use Database\Seeders\LabCatalogSeeder;

/**
 * Consulta › «Imprimir indicación»: the studies the doctor ordered in this
 * consultation, without prices, so the patient can do them elsewhere.
 */
beforeEach(function () {
    $this->seed(LabCatalogSeeder::class);
    $this->seed(ImagingCatalogSeeder::class);
    $this->user = User::factory()->create();
    $this->user->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'name' => 'Dr. Franklin Rodríguez',
        'exequatur' => '123-45',
        'user_id' => $this->user->id,
        'specialty_id' => Specialty::factory()->create(['name' => 'Medicina Interna'])->id,
        'is_active' => true,
    ]);
    $this->patient = Patient::factory()->create(['first_names' => 'Rosa María', 'last_names' => 'Peña']);
    $this->actingAs($this->user)->post('/consulta/atender', ['patient_id' => $this->patient->id])->assertSessionHasNoErrors();
    $this->turn = Turn::sole();
    $this->glucosa = LabTest::where('code', '130')->first();
    $this->hemograma = LabTest::where('code', '104')->first();
    $this->sono = ImagingStudy::where('code', 'I-02')->first();
});

test('the doctor prints the indication of the studies of the consultation', function () {
    $this->actingAs($this->user)->post("/consulta/turnos/{$this->turn->id}/estudios", [
        'lab_test_ids' => [$this->glucosa->id, $this->hemograma->id],
        'imaging_study_ids' => [$this->sono->id],
        'indication' => 'Dolor en hipocondrio derecho.',
    ])->assertSessionHasNoErrors();
    // A cancelled order is not printed
    $this->actingAs($this->user)->post("/consulta/turnos/{$this->turn->id}/estudios", ['lab_test_ids' => [LabTest::where('code', '109')->value('id')]]);
    LabOrder::latest('id')->first()->update(['status' => 'cancelada']);

    $this->actingAs($this->user)
        ->get("/consulta/turnos/{$this->turn->id}/estudios/imprimir")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('consulta/indicacion-imprimir')
            ->has('clinic')
            ->where('indication.patient.full_name', 'Rosa María Peña')
            ->where('indication.doctor.name', 'Dr. Franklin Rodríguez')
            ->where('indication.doctor.exequatur', '123-45')
            ->where('indication.doctor.specialty', 'Medicina Interna')
            ->where('indication.lab', [$this->glucosa->name, $this->hemograma->name])
            ->where('indication.imaging', ['Sonografía abdominal'])
            ->where('indication.clinical_indication', 'Dolor en hipocondrio derecho.')
            // No prices: it is a medical indication, not a quote
            ->missing('indication.total')
        );
});

test('only the doctor of the consultation prints it, also after the discharge', function () {
    $this->actingAs($this->user)->post("/consulta/turnos/{$this->turn->id}/estudios", ['lab_test_ids' => [$this->glucosa->id]]);
    $this->turn->update(['status' => 'atendido']);

    $this->actingAs($this->user)->get("/consulta/turnos/{$this->turn->id}/estudios/imprimir")->assertOk();

    $other = User::factory()->create();
    $other->assignRole('medico');
    Doctor::factory()->create(['user_id' => $other->id, 'specialty_id' => $this->doctor->specialty_id, 'is_active' => true]);
    $this->actingAs($other)->get("/consulta/turnos/{$this->turn->id}/estudios/imprimir")->assertForbidden();
});

test('consulta tells which studies of the consultation can be printed', function () {
    $this->actingAs($this->user)->get('/consulta')->assertInertia(fn ($page) => $page->where('turns_en_consulta.0.has_studies', false));

    $this->actingAs($this->user)->post("/consulta/turnos/{$this->turn->id}/estudios", ['imaging_study_ids' => [$this->sono->id]]);

    $this->actingAs($this->user)->get('/consulta')->assertInertia(fn ($page) => $page->where('turns_en_consulta.0.has_studies', true));
});
