<?php

use App\Models\Account;
use App\Models\Doctor;
use App\Models\LabOrder;
use App\Models\LabResult;
use App\Models\LabTest;
use App\Models\LabTestParameter;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Some references differ for men and women (hemoglobin, creatinine…): a
 * parameter keeps the men's range in min/max and the women's in
 * female_min/female_max, and each patient gets theirs.
 */
function hemoglobin(): LabTestParameter
{
    $test = LabTest::create(['code' => '104', 'name' => 'Hemograma', 'category' => 'Hematología', 'price' => 30000]);

    return $test->parameters()->create([
        'position' => 1, 'name' => 'Hemoglobina', 'result_type' => 'numerico', 'unit' => 'g/dL',
        'min' => 13.5, 'max' => 17.5, 'female_min' => 12, 'female_max' => 15.5,
    ]);
}

test('the reference shows both ranges, or the one of the patient', function () {
    $p = hemoglobin();

    expect($p->referenceText())->toBe('H: 13.5 – 17.5 · M: 12 – 15.5 g/dL')
        ->and($p->referenceText('M'))->toBe('13.5 – 17.5 g/dL')
        ->and($p->referenceText('F'))->toBe('12 – 15.5 g/dL');

    // 13 is normal for a woman and low for a man
    expect($p->isOutOfRange('13', 'F'))->toBeFalse()
        ->and($p->isOutOfRange('13', 'M'))->toBeTrue()
        ->and($p->isOutOfRange('16', 'F'))->toBeTrue()
        ->and($p->isOutOfRange('16', 'M'))->toBeFalse()
        // Sex unknown: only outside both ranges
        ->and($p->isOutOfRange('13', null))->toBeFalse()
        ->and($p->isOutOfRange('11', null))->toBeTrue();
});

test('a parameter with one range works as before', function () {
    $test = LabTest::create(['code' => '130', 'name' => 'Glucosa', 'category' => 'Química', 'price' => 25000]);
    $p = $test->parameters()->create(['position' => 1, 'name' => 'Glucosa', 'result_type' => 'numerico', 'unit' => 'mg/dL', 'min' => 70, 'max' => 100]);

    expect($p->referenceText())->toBe('70 – 100 mg/dL')
        ->and($p->referenceText('F'))->toBe('70 – 100 mg/dL')
        ->and($p->isOutOfRange('126', 'F'))->toBeTrue();
});

test('the catalog saves the range for women', function () {
    $admin = User::factory()->create();
    $admin->assignRole('administrador');
    $payload = [
        'code' => '131', 'name' => 'Creatinina', 'category' => 'Química', 'price' => 0,
        'parameters' => [[
            'name' => 'Creatinina', 'result_type' => 'numerico', 'unit' => 'mg/dL',
            'min' => 0.7, 'max' => 1.3, 'female_min' => 0.6, 'female_max' => 1.1,
        ]],
    ];

    $this->actingAs($admin)->post('/admin/analisis', $payload)->assertSessionHasNoErrors();
    $p = LabTest::sole()->parameters()->sole();
    expect($p->referenceText())->toBe('H: 0.7 – 1.3 · M: 0.6 – 1.1 mg/dL');

    $this->actingAs($admin)->get('/admin/analisis')
        ->assertInertia(fn ($page) => $page
            ->where('tests.0.parameters.0.female_min', 0.6)
            ->where('tests.0.parameters.0.female_max', 1.1));

    $payload['code'] = '132';
    $payload['parameters'][0]['female_max'] = 0.5;
    $this->actingAs($admin)->post('/admin/analisis', $payload)
        ->assertSessionHasErrors(['parameters.0.female_max']);
});

test('the sample takes the reference of the patient and the results are flagged by sex', function () {
    $p = hemoglobin();
    $bio = User::factory()->create();
    $bio->assignRole('bioanalista');
    $medico = User::factory()->create();
    $medico->assignRole('medico');
    $doctor = Doctor::factory()->create([
        'user_id' => $medico->id, 'specialty_id' => Specialty::factory()->create()->id, 'is_active' => true,
    ]);

    foreach (['F' => false, 'M' => true] as $sex => $flagged) {
        $patient = Patient::factory()->create(['sex' => $sex]);
        $turn = Turn::factory()->create([
            'doctor_id' => $doctor->id, 'patient_id' => $patient->id, 'status' => 'en_consulta', 'arrived_at' => now(),
        ]);
        Account::create(['patient_id' => $patient->id, 'service_date' => today()->toDateString(), 'status' => 'abierta', 'opened_at' => now()]);
        $this->actingAs($medico)->post("/consulta/turnos/{$turn->id}/estudios", ['lab_test_ids' => [$p->lab_test_id]])
            ->assertSessionHasNoErrors();
        $order = LabOrder::latest('id')->first();
        $this->actingAs($bio)->post("/laboratorio/ordenes/{$order->id}/facturar")->assertSessionHasNoErrors();
        $this->actingAs($bio)->post("/laboratorio/ordenes/{$order->id}/muestra")->assertSessionHasNoErrors();

        $result = LabResult::latest('id')->first();
        expect($result->reference)->toBe($sex === 'F' ? '12 – 15.5 g/dL' : '13.5 – 17.5 g/dL');

        $this->actingAs($bio)->post("/laboratorio/ordenes/{$order->id}/resultados", ['results' => [$result->id => '13']])
            ->assertSessionHasNoErrors();
        expect($result->fresh()->out_of_range)->toBe($flagged);
    }
});

test('the migration of the range for women can be rolled back', function () {
    $path = 'database/migrations/2026_12_21_100000_add_female_range_to_lab_test_parameters.php';

    $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
    expect(Schema::hasColumn('lab_test_parameters', 'female_min'))->toBeFalse();

    $this->artisan('migrate', ['--path' => $path, '--force' => true])->assertSuccessful();
    expect(Schema::hasColumns('lab_test_parameters', ['female_min', 'female_max']))->toBeTrue();
});
