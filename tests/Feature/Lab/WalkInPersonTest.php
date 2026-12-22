<?php

use App\Models\ImagingOrder;
use App\Models\ImagingStudy;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\ImagingCatalogSeeder;
use Database\Seeders\LabCatalogSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Someone who comes from outside only for analyses or imaging is not
 * registered as a patient: the name, age and sex are enough. Behind the
 * scenes it is a patient marked «sin registro» (so the invoice, the cash
 * register and the results work as always), kept out of Pacientes and of
 * every patient search: it is only for that order.
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-22 10:00', 'America/Santo_Domingo'));
    $this->seed(LabCatalogSeeder::class);
    $this->recepcion = User::factory()->create();
    $this->recepcion->givePermissionTo(['module.registro.access', 'module.pacientes.access']);
    $this->hemograma = LabTest::where('code', '104')->first();
});

function walkInPerson(array $extra = []): array
{
    return [
        'walk_in' => true,
        'walk_in_name' => '  María Rosario  ',
        'walk_in_age' => 34,
        'sex' => 'F',
        'attention_type' => 'analisis',
        'lab_test_ids' => [test()->hemograma->id],
        ...$extra,
    ];
}

test('a person from outside needs only name, age and sex', function () {
    $this->actingAs($this->recepcion)->post('/registro', walkInPerson())
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    $person = Patient::sole();
    expect($person->full_name)->toBe('María Rosario')
        ->and($person->age)->toBe(34)
        ->and($person->sex)->toBe('F')
        ->and($person->is_walk_in)->toBeTrue()
        ->and($person->document_type)->toBe('no_tiene')
        ->and($person->phone)->toBeNull();

    $order = LabOrder::sole();
    expect($order->patient_id)->toBe($person->id)
        ->and($order->status)->toBe('facturada')
        ->and(Invoice::sole()->patient_id)->toBe($person->id);
});

test('imaging works the same', function () {
    $this->seed(ImagingCatalogSeeder::class);
    $study = ImagingStudy::where('is_active', true)->first();

    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPerson(['lab_test_ids' => [], 'imaging_study_ids' => [$study->id]]))
        ->assertSessionHasNoErrors();

    expect(ImagingOrder::sole()->patient->is_walk_in)->toBeTrue();
});

test('name, age and sex are required; nothing else is', function () {
    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPerson(['walk_in_name' => ' ', 'walk_in_age' => null, 'sex' => null]))
        ->assertSessionHasErrors([
            'walk_in_name' => 'Escribe el nombre.',
            'walk_in_age' => 'Escribe la edad.',
            'sex' => 'Elige el sexo.',
        ]);
    $this->actingAs($this->recepcion)->post('/registro', walkInPerson(['walk_in_age' => 121]))
        ->assertSessionHasErrors(['walk_in_age']);

    // Only for analyses or imaging: a consultation registers the patient
    $this->actingAs($this->recepcion)->post('/registro', walkInPerson(['attention_type' => 'consulta']))
        ->assertSessionHasErrors(['walk_in']);
    expect(Patient::count())->toBe(0);
});

test('it is kept out of Pacientes and of the patient searches', function () {
    $this->actingAs($this->recepcion)->post('/registro', walkInPerson());
    Patient::factory()->create(['first_names' => 'María', 'last_names' => 'Registrada']);

    $this->actingAs($this->recepcion)->get('/pacientes')
        ->assertInertia(fn ($page) => $page->where('counts.total', 1));
    $this->actingAs($this->recepcion)->get('/pacientes?q=Rosario')
        ->assertInertia(fn ($page) => $page->where('counts.total', 0));

    $found = $this->actingAs($this->recepcion)->getJson('/registro/pacientes/buscar?q=María')->json();
    expect(collect($found)->pluck('full_name')->all())->toBe(['María Registrada']);
});

test('the lab still finds its order by the name', function () {
    $this->recepcion->givePermissionTo('module.lab.access');
    $this->actingAs($this->recepcion)->post('/registro', walkInPerson());
    LabOrder::sole()->update(['status' => 'validada', 'validated_at' => now()]);

    $this->actingAs($this->recepcion)->get('/laboratorio?vista=historial&q=Rosario')
        ->assertInertia(fn ($page) => $page->where('history.data.0.patient.full_name', 'María Rosario'));
});

test('the migration adds and removes the mark', function () {
    expect(Schema::hasColumn('patients', 'is_walk_in'))->toBeTrue();

    $migration = require database_path('migrations/2026_12_22_100000_add_is_walk_in_to_patients.php');
    $migration->down();
    expect(Schema::hasColumn('patients', 'is_walk_in'))->toBeFalse();
    $migration->up();
    expect(Schema::hasColumn('patients', 'is_walk_in'))->toBeTrue();
});
