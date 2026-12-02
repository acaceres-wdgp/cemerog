<?php

use App\Actions\Emergencia\AdmitToEmergency;
use App\Actions\Img\PerformImagingStudy;
use App\Actions\Img\SaveImagingReport;
use App\Actions\Lab\SaveLabResults;
use App\Actions\Lab\TakeLabSample;
use App\Actions\OrderStudies;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Doctor;
use App\Models\EmergencyCubicle;
use App\Models\ImagingOrder;
use App\Models\ImagingStudy;
use App\Models\LabOrder;
use App\Models\LabResult;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\User;
use Database\Seeders\ImagingCatalogSeeder;
use Database\Seeders\LabCatalogSeeder;

beforeEach(function () {
    $this->seed(LabCatalogSeeder::class);
    $this->seed(ImagingCatalogSeeder::class);
    $this->medico = User::factory()->create();
    $this->medico->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'user_id' => $this->medico->id,
        'specialty_id' => Specialty::factory()->create()->id,
        'is_active' => true,
    ]);
    $this->enfermera = User::factory()->create();
    $this->enfermera->assignRole('enfermeria');
    $this->bio = User::factory()->create();
    $this->bio->assignRole('bioanalista');
    $this->tecnico = User::factory()->create(['name' => 'Lic. Ramírez']);
    $this->tecnico->assignRole('imagenes');
    $this->emergency = app(AdmitToEmergency::class)->handle(
        Patient::factory()->create(), null, EmergencyCubicle::first()->id, $this->doctor->id, 'Dolor torácico', $this->medico,
    );
    app(OrderStudies::class)->handle(
        $this->emergency->patient, 'emergencia', ['emergency_id' => $this->emergency->id, 'doctor_id' => $this->doctor->id],
        [LabTest::where('code', '130')->value('id')], [ImagingStudy::where('code', 'I-02')->value('id')], 'Dolor torácico', $this->medico,
    );
    $this->lab = LabOrder::sole();
    $this->img = ImagingOrder::sole();
});

function validateLab(LabOrder $order, User $bio): void
{
    app(TakeLabSample::class)->handle($order, $bio);
    $values = LabResult::whereIn('lab_order_item_id', $order->items()->pluck('id'))->pluck('id')
        ->mapWithKeys(fn (int $id): array => [$id => '98'])->all();
    app(SaveLabResults::class)->handle($order->fresh(), $values, $bio, validate: true);
}

function signImaging(ImagingOrder $order, User $tecnico): void
{
    app(PerformImagingStudy::class)->handle($order, $tecnico);
    app(SaveImagingReport::class)->handle($order->fresh(), 'Hígado de tamaño normal.', 'Sin alteraciones.', $tecnico, sign: true);
}

/** What the emergency screen asks for every few seconds */
function reloadStudies($test, User $user)
{
    $version = app(HandleInertiaRequests::class)->version(request());

    return $test->actingAs($user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'emergencia/show',
            'X-Inertia-Partial-Data' => 'lab_orders,imaging_orders',
        ])
        ->get("/emergencia/{$test->emergency->id}")
        ->assertOk()
        ->assertJsonMissingPath('props.vitals');
}

test('the studies reload alone and bring the results once they are ready', function () {
    reloadStudies($this, $this->enfermera)
        ->assertJsonPath('props.lab_orders.0.status', 'ordenada')
        ->assertJsonPath('props.lab_orders.0.results', [])
        ->assertJsonPath('props.imaging_orders.0.report', null);

    validateLab($this->lab, $this->bio);
    signImaging($this->img, $this->tecnico);

    reloadStudies($this, $this->enfermera)
        ->assertJsonPath('props.lab_orders.0.status', 'validada')
        ->assertJsonPath('props.lab_orders.0.results.0.value', '98')
        ->assertJsonPath('props.imaging_orders.0.status', 'listo')
        ->assertJsonPath('props.imaging_orders.0.report.conclusion', 'Sin alteraciones.')
        ->assertJsonPath('props.imaging_orders.0.report.signed_by', 'Lic. Ramírez');
});

test('the nurse prints the results from emergency once they are ready', function () {
    // Not before: nothing to read yet, and the order is the lab's work
    $this->actingAs($this->enfermera)->get("/laboratorio/ordenes/{$this->lab->id}/imprimir")->assertForbidden();
    $this->actingAs($this->enfermera)->get("/imagenes/ordenes/{$this->img->id}/imprimir")->assertForbidden();

    validateLab($this->lab, $this->bio);
    signImaging($this->img, $this->tecnico);

    $this->actingAs($this->enfermera)
        ->get("/laboratorio/ordenes/{$this->lab->id}/imprimir")
        ->assertInertia(fn ($page) => $page->component('lab/imprimir')->where('order.number', $this->lab->number));
    $this->actingAs($this->enfermera)
        ->get("/imagenes/ordenes/{$this->img->id}/imprimir")
        ->assertInertia(fn ($page) => $page->component('img/imprimir')->where('order.conclusion', 'Sin alteraciones.'));
});

test('whoever has no access to the patient\'s studies does not print them', function () {
    validateLab($this->lab, $this->bio);
    signImaging($this->img, $this->tecnico);
    $caja = User::factory()->create();
    $caja->assignRole('caja');

    $this->actingAs($caja)->get("/laboratorio/ordenes/{$this->lab->id}/imprimir")->assertForbidden();
    $this->actingAs($caja)->get("/imagenes/ordenes/{$this->img->id}/imprimir")->assertForbidden();
});

test('the lab and imaging staff, and the doctor, print at any step, as before', function () {
    $this->actingAs($this->medico)->get("/laboratorio/ordenes/{$this->lab->id}/imprimir")->assertOk();
    $this->actingAs($this->bio)->get("/laboratorio/ordenes/{$this->lab->id}/imprimir")->assertOk();
    $this->actingAs($this->tecnico)->get("/imagenes/ordenes/{$this->img->id}/imprimir")->assertOk();
});
