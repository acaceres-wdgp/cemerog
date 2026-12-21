<?php

use App\Models\LabTest;
use App\Models\StudyCategory;

/**
 * cemerog:import-lab-catalog: the analyses the clinic does
 * (database/data/laboratorio-inicial.json) load once, with their
 * parameters and references and without price: the clinic sets prices.
 */
function labCatalogJson(array $tests, array $categories = ['Panel Básico']): string
{
    $path = tempnam(sys_get_temp_dir(), 'lab').'.json';
    file_put_contents($path, json_encode(['categories' => $categories, 'tests' => $tests]));

    return $path;
}

function hemogramaEntry(array $overrides = []): array
{
    return [
        'code' => 'PB-01', 'name' => 'Hemograma completo', 'category' => 'Panel Básico',
        'preparation' => 'No requiere ayuno.',
        'parameters' => [
            ['name' => 'Leucocitos', 'result_type' => 'numerico', 'unit' => '×10³/µL', 'min' => 4.5, 'max' => 11],
            ['name' => 'Hemoglobina', 'result_type' => 'numerico', 'unit' => 'g/dL', 'min' => 13.5, 'max' => 17.5, 'female_min' => 12, 'female_max' => 15.5],
        ],
        ...$overrides,
    ];
}

test('it creates the categories and the analyses with their references, without price', function () {
    $json = labCatalogJson([
        hemogramaEntry(),
        ['code' => 'SER-01', 'name' => 'VDRL', 'category' => 'Serología', 'preparation' => null,
            'parameters' => [['name' => 'VDRL', 'result_type' => 'texto', 'normal_text' => 'NO REACTIVO']]],
    ], ['Panel Básico', 'Serología']);

    $this->artisan('cemerog:import-lab-catalog', ['file' => $json])
        ->expectsOutputToContain('Categorías creadas: 1')
        ->expectsOutputToContain('Análisis creados: 2')
        ->assertSuccessful();

    // Serología already came with the system; the new ones go after
    expect(StudyCategory::names('laboratorio'))->toBe(['Hematología', 'Química', 'Serología', 'Uroanálisis', 'Panel Básico']);

    $hemograma = LabTest::where('code', 'PB-01')->sole();
    expect($hemograma->name)->toBe('Hemograma completo')
        ->and($hemograma->category)->toBe('Panel Básico')
        ->and($hemograma->price)->toBe(0)
        ->and($hemograma->is_active)->toBeTrue()
        ->and($hemograma->preparation)->toBe('No requiere ayuno.')
        ->and($hemograma->parameters->pluck('name')->all())->toBe(['Leucocitos', 'Hemoglobina'])
        ->and($hemograma->parameters[0]->referenceText())->toBe('4.5 – 11 ×10³/µL')
        ->and($hemograma->parameters[1]->referenceText())->toBe('H: 13.5 – 17.5 · M: 12 – 15.5 g/dL');

    expect(LabTest::where('code', 'SER-01')->sole()->parameters()->sole()->referenceText())->toBe('NO REACTIVO');
});

test('what the clinic already created stays as it is', function () {
    $mine = LabTest::create(['code' => '104', 'name' => 'HEMOGRAMA  completo', 'category' => 'Hematología', 'price' => 30000]);
    LabTest::create(['code' => 'PB-02', 'name' => 'Otra cosa', 'category' => 'Hematología', 'price' => 10000]);

    $json = labCatalogJson([
        hemogramaEntry(),
        hemogramaEntry(['code' => 'PB-02', 'name' => 'Glucosa']),
        hemogramaEntry(['code' => 'PB-03', 'name' => 'Creatinina']),
    ]);

    $this->artisan('cemerog:import-lab-catalog', ['file' => $json])
        ->expectsOutputToContain('Análisis creados: 1')
        ->expectsOutputToContain('Ya existían: 2')
        ->assertSuccessful();

    expect($mine->fresh()->price)->toBe(30000)
        ->and(LabTest::count())->toBe(3)
        ->and(StudyCategory::where('name', 'Panel Básico')->count())->toBe(1);

    // Running it again changes nothing
    $this->artisan('cemerog:import-lab-catalog', ['file' => $json])
        ->expectsOutputToContain('Análisis creados: 0')
        ->assertSuccessful();
});

test('a dry run saves nothing', function () {
    $this->artisan('cemerog:import-lab-catalog', ['file' => labCatalogJson([hemogramaEntry()]), '--dry-run' => true])
        ->expectsOutputToContain('Simulación')
        ->expectsOutputToContain('Análisis creados: 1')
        ->assertSuccessful();

    expect(LabTest::count())->toBe(0)->and(StudyCategory::where('name', 'Panel Básico')->exists())->toBeFalse();
});

test('a malformed file loads nothing', function () {
    $json = labCatalogJson([
        hemogramaEntry(),
        hemogramaEntry(['code' => 'PB-02', 'name' => 'Glucosa', 'parameters' => [
            ['name' => 'Glucosa', 'result_type' => 'numerico', 'min' => 100, 'max' => 70],
        ]]),
    ]);

    $this->artisan('cemerog:import-lab-catalog', ['file' => $json])
        ->expectsOutputToContain('Glucosa')
        ->assertFailed();
    expect(LabTest::count())->toBe(0);

    $this->artisan('cemerog:import-lab-catalog', ['file' => '/no/existe.json'])->assertFailed();
});

test('the catalog of the clinic is in the repository and loads', function () {
    $this->artisan('cemerog:import-lab-catalog')
        ->expectsOutputToContain('Categorías creadas: 11')
        ->expectsOutputToContain('Análisis creados: 133')
        ->assertSuccessful();

    expect(LabTest::where('name', 'Hemograma completo')->sole()->parameters()->count())->toBe(14)
        ->and(LabTest::where('category', 'H. Pylori')->orderBy('code')->pluck('name')->all())
        ->toBe(['Test de aliento (H. pylori)', 'H. pylori IgA', 'H. pylori IgG', 'H. pylori IgM']);
});
