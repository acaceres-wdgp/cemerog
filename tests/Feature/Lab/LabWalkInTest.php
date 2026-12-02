<?php

use App\Models\AccountCharge;
use App\Models\ImagingOrder;
use App\Models\ImagingStudy;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\ResultAccessCode;
use App\Models\Turn;
use App\Models\User;
use Database\Seeders\ImagingCatalogSeeder;
use Database\Seeders\LabCatalogSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(LabCatalogSeeder::class);
    $this->recepcion = User::factory()->create();
    $this->recepcion->givePermissionTo('module.registro.access');
    $this->hemograma = LabTest::where('code', '104')->first();
    $this->glucosa = LabTest::where('code', '130')->first();
});

function walkInPayload(array $tests, array $extra = []): array
{
    return [
        'document_type' => 'cedula',
        'document_number' => '001-1234567-8',
        'first_names' => 'Ana',
        'last_names' => 'Pérez',
        'birth_date' => '1990-05-15',
        'sex' => 'F',
        'phone' => '809-555-0001',
        'attention_type' => 'analisis',
        'lab_test_ids' => $tests,
        ...$extra,
    ];
}

test('registro offers the active lab catalog and opens on «estudios» from the lab button', function () {
    LabTest::where('code', '120')->update(['is_active' => false]);

    $this->actingAs($this->recepcion)
        ->get('/registro?tipo=estudios')
        ->assertInertia(fn (Assert $page) => $page
            ->component('registro/index')
            ->where('initialType', 'analisis')
            ->has('labCatalog', LabTest::where('is_active', true)->count())
        );

    $this->actingAs($this->recepcion)
        ->get('/registro')
        ->assertInertia(fn (Assert $page) => $page->where('initialType', 'consulta'));
});

test('a walk-in patient is registered with a lab order without consulta, billed right away', function () {
    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPayload(
            [$this->hemograma->id, $this->glucosa->id],
            ['external_doctor' => 'Dra. Pérez (externa)'],
        ))
        ->assertRedirect('/pacientes')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.type', 'success');

    $patient = Patient::where('first_names', 'Ana')->firstOrFail();
    $order = LabOrder::with('items')->firstOrFail();

    expect($order->patient_id)->toBe($patient->id)
        ->and($order->origin)->toBe('externo')
        ->and($order->status)->toBe('facturada')
        ->and($order->external_doctor)->toBe('Dra. Pérez (externa)')
        ->and($order->items->pluck('name')->all())->toBe([$this->hemograma->name, $this->glucosa->name])
        ->and(Turn::count())->toBe(0);

    // Its invoice, pending to be paid in Caja, with the results code
    $invoice = Invoice::sole();
    expect($invoice->status)->toBe('pendiente')
        ->and($invoice->total)->toBe($this->hemograma->price + $this->glucosa->price)
        ->and($invoice->patient_id)->toBe($patient->id)
        ->and(ResultAccessCode::where('account_id', $invoice->account_id)->exists())->toBeTrue()
        ->and(AccountCharge::count())->toBe(2);
});

test('whoever collects goes to Caja with the invoice open', function () {
    $this->recepcion->givePermissionTo(['module.caja.access', 'module.lab.access']);

    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPayload([$this->hemograma->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect('/facturacion?factura='.Invoice::sole()->id);
});

test('lab and imaging without consulta go in a single invoice', function () {
    $this->seed(ImagingCatalogSeeder::class);
    $study = ImagingStudy::where('code', 'I-02')->first();

    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPayload([$this->glucosa->id], ['imaging_study_ids' => [$study->id]]))
        ->assertSessionHasNoErrors();

    expect(Invoice::count())->toBe(1)
        ->and(Invoice::sole()->lines()->pluck('type')->sort()->values()->all())->toBe(['imagen', 'laboratorio'])
        ->and(LabOrder::sole()->status)->toBe('facturada')
        ->and(ImagingOrder::sole()->status)->toBe('facturada');
});

test('a user with lab access goes straight to the lab queue', function () {
    $this->recepcion->givePermissionTo('module.lab.access');
    $patient = Patient::factory()->create();

    $this->actingAs($this->recepcion)
        ->post('/registro', [
            'patient_id' => $patient->id,
            'document_type' => $patient->document_type,
            'document_number' => $patient->document_number,
            'attention_type' => 'analisis',
            'lab_test_ids' => [$this->glucosa->id],
        ])
        ->assertRedirect('/laboratorio');

    expect(LabOrder::first()->patient_id)->toBe($patient->id);
});

test('a walk-in order needs at least one active analysis and no doctor', function () {
    LabTest::where('id', $this->glucosa->id)->update(['is_active' => false]);

    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPayload([]))
        ->assertSessionHasErrors('lab_test_ids');

    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPayload([$this->glucosa->id]))
        ->assertSessionHasErrors('lab_test_ids.0');

    expect(LabOrder::count())->toBe(0)
        ->and(Patient::count())->toBe(0);
});

test('a consulta still requires a doctor', function () {
    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPayload([], ['attention_type' => 'consulta']))
        ->assertSessionHasErrors('doctor_id');
});

test('a walk-in patient can come only for imaging', function () {
    $this->seed(ImagingCatalogSeeder::class);
    $this->recepcion->givePermissionTo('module.img.access');
    $study = ImagingStudy::where('code', 'I-02')->first();

    $this->actingAs($this->recepcion)
        ->post('/registro', walkInPayload([], ['imaging_study_ids' => [$study->id]]))
        ->assertSessionHasNoErrors()
        ->assertRedirect('/imagenes');

    $order = ImagingOrder::firstOrFail();
    expect($order->origin)->toBe('externo')
        ->and($order->name)->toBe('Sonografía abdominal')
        ->and($order->status)->toBe('facturada')
        ->and(LabOrder::count())->toBe(0)
        ->and(Invoice::sole()->total)->toBe($study->price);
});

test('registro offers the active imaging catalog', function () {
    $this->seed(ImagingCatalogSeeder::class);

    $this->actingAs($this->recepcion)
        ->get('/registro?tipo=estudios')
        ->assertInertia(fn (Assert $page) => $page->has('imagingCatalog', 5));
});

test('«Orden sin consulta» keeps the type for an existing patient and opens on imaging from Imágenes', function () {
    $patient = Patient::factory()->create();

    $this->actingAs($this->recepcion)
        ->get("/registro?paciente={$patient->id}&tipo=estudios")
        ->assertInertia(fn (Assert $page) => $page
            ->where('patient.id', $patient->id)
            ->where('initialType', 'analisis')
            ->where('initialStudiesTab', 'lab')
        );

    $this->actingAs($this->recepcion)
        ->get('/registro?tipo=imagenes')
        ->assertInertia(fn (Assert $page) => $page
            ->where('initialType', 'analisis')
            ->where('initialStudiesTab', 'img')
        );

    $this->actingAs($this->recepcion)
        ->get("/registro?paciente={$patient->id}&tipo=emergencia")
        ->assertInertia(fn (Assert $page) => $page->where('initialType', 'emergencia'));
});
