<?php

use App\Actions\Emergencia\AdmitToEmergency;
use App\Actions\Img\CreateImagingOrders;
use App\Models\AccountCharge;
use App\Models\Doctor;
use App\Models\EmergencyCubicle;
use App\Models\ImagingOrder;
use App\Models\ImagingStudy;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\ResultAccessCode;
use App\Models\Specialty;
use App\Models\User;
use Database\Seeders\ImagingCatalogSeeder;

/** Imágenes: as in the lab, a study from Consulta is billed before it is done */
beforeEach(function () {
    $this->seed(ImagingCatalogSeeder::class);
    $this->tecnico = User::factory()->create();
    $this->tecnico->assignRole('imagenes');
    $this->medico = User::factory()->create();
    $this->medico->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'user_id' => $this->medico->id, 'specialty_id' => Specialty::factory()->create()->id, 'is_active' => true,
    ]);
    $this->patient = Patient::factory()->create();
    $this->study = ImagingStudy::where('code', 'I-02')->first();
    [$this->order] = app(CreateImagingOrders::class)->handle(
        $this->patient, 'consulta', ['doctor_id' => $this->doctor->id], [$this->study->id], null, $this->medico,
    );
});

test('a study from consulta is billed, then performed without charging again', function () {
    $this->actingAs($this->tecnico)->get('/imagenes')->assertInertia(fn ($page) => $page
        ->where('orders.0.needs_billing', true)->where('orders.0.invoice', null));
    $this->actingAs($this->tecnico)->post("/imagenes/ordenes/{$this->order->id}/realizado")
        ->assertSessionHasErrors(['order' => 'Factura el estudio antes de realizarlo.']);

    $this->actingAs($this->tecnico)->post("/imagenes/ordenes/{$this->order->id}/facturar")->assertSessionHasNoErrors();

    $invoice = Invoice::sole();
    expect($this->order->fresh()->status)->toBe('facturada')
        ->and($invoice->total)->toBe($this->study->price)
        ->and($invoice->lines()->sole()->type)->toBe('imagen')
        ->and(ResultAccessCode::where('account_id', $invoice->account_id)->exists())->toBeTrue();
    $this->actingAs($this->tecnico)->get("/imagenes/ordenes/{$this->order->id}")->assertInertia(fn ($page) => $page
        ->where('order.status', 'facturada')->where('order.invoice.id', $invoice->id));
    $this->actingAs($this->tecnico)->get("/facturacion/facturas/{$invoice->id}/imprimir")->assertOk();

    $this->actingAs($this->tecnico)->post("/imagenes/ordenes/{$this->order->id}/realizado")->assertSessionHasNoErrors();
    expect($this->order->fresh()->status)->toBe('realizado')
        ->and(AccountCharge::where('type', 'imagen')->count())->toBe(1);
});

test('an emergency study is performed and charged to the stay, as before', function () {
    $emergency = app(AdmitToEmergency::class)->handle(
        Patient::factory()->create(), null, EmergencyCubicle::first()->id, $this->doctor->id, 'Dolor', $this->medico,
    );
    [$order] = app(CreateImagingOrders::class)->handle(
        $emergency->patient, 'emergencia', ['emergency_id' => $emergency->id, 'doctor_id' => $this->doctor->id], [$this->study->id], null, $this->medico,
    );

    $this->actingAs($this->tecnico)->post("/imagenes/ordenes/{$order->id}/facturar")->assertSessionHasErrors(['order']);
    $this->actingAs($this->tecnico)->post("/imagenes/ordenes/{$order->id}/realizado")->assertSessionHasNoErrors();

    expect(AccountCharge::where('account_id', $emergency->account_id)->where('type', 'imagen')->count())->toBe(1)
        ->and(Invoice::count())->toBe(0);
});

test('only imaging bills its studies', function () {
    $lab = User::factory()->create();
    $lab->assignRole('bioanalista');

    $this->actingAs($lab)->post("/imagenes/ordenes/{$this->order->id}/facturar")->assertForbidden();
    expect(ImagingOrder::sole()->status)->toBe('ordenada');
});
