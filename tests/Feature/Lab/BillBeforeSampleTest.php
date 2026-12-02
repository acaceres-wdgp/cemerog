<?php

use App\Actions\Emergencia\AdmitToEmergency;
use App\Models\Account;
use App\Models\AccountCharge;
use App\Models\Doctor;
use App\Models\EmergencyCubicle;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LabResult;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\ResultAccessCode;
use App\Models\Specialty;
use App\Models\Turn;
use App\Models\User;
use Database\Seeders\LabCatalogSeeder;

/**
 * Laboratorio: an order from Consulta is «Indicada»; the lab bills it (an
 * invoice with only those analyses and the results code) before taking the
 * sample. Emergencia and Internamiento keep billing at discharge.
 */
beforeEach(function () {
    $this->seed(LabCatalogSeeder::class);
    $this->bio = User::factory()->create(['name' => 'Lic. Rubén Sosa']);
    $this->bio->assignRole('bioanalista');
    $this->medico = User::factory()->create();
    $this->medico->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'user_id' => $this->medico->id, 'specialty_id' => Specialty::factory()->create()->id,
        'is_active' => true, 'consultation_price' => 150000,
    ]);
    $this->patient = Patient::factory()->create();
    $this->glucosa = LabTest::where('code', '130')->first();
    $this->gestatest = LabTest::where('code', '109')->first();

    // In consultation, with the consultation charged to the account of the day
    $this->actingAs($this->medico)->post('/consulta/atender', ['patient_id' => $this->patient->id])->assertSessionHasNoErrors();
    $this->turn = Turn::sole();
    $this->actingAs($this->medico)
        ->post("/consulta/turnos/{$this->turn->id}/estudios", ['lab_test_ids' => [$this->glucosa->id, $this->gestatest->id]])
        ->assertSessionHasNoErrors();
    $this->order = LabOrder::sole();
});

test('an order from consulta is «Indicada» and the lab bills it', function () {
    expect($this->order->status)->toBe('ordenada');
    $this->actingAs($this->bio)->get('/laboratorio')->assertInertia(fn ($page) => $page
        ->where('orders.0.status', 'ordenada')
        ->where('orders.0.needs_billing', true)
    );

    $this->actingAs($this->bio)
        ->post("/laboratorio/ordenes/{$this->order->id}/facturar")
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $order = $this->order->fresh();
    expect($order->status)->toBe('facturada');

    // An invoice with only the analyses, pending to be paid in Caja
    $invoice = Invoice::sole();
    expect($invoice->status)->toBe('pendiente')
        ->and($invoice->total)->toBe($this->glucosa->price + $this->gestatest->price)
        ->and($invoice->lines()->pluck('type')->unique()->all())->toBe(['laboratorio'])
        ->and($invoice->account->status)->toBe('facturada')
        ->and($invoice->issued_by)->toBe($this->bio->id);

    // With the results code, on the invoice the lab prints
    expect(ResultAccessCode::where('account_id', $invoice->account_id)->count())->toBe(1);
    $this->actingAs($this->bio)->get("/facturacion/facturas/{$invoice->id}/imprimir")
        ->assertInertia(fn ($page) => $page->component('caja/factura-imprimir')->whereNot('results_access', null));
    $this->actingAs($this->bio)->get('/laboratorio')->assertInertia(fn ($page) => $page
        ->where('orders.0.status', 'facturada')
        ->where('orders.0.invoice.id', $invoice->id)
        ->where('orders.0.invoice.number', $invoice->number)
    );

    // The consultation stays in the account of the day, apart
    $day = Account::where('status', 'abierta')->sole();
    expect($day->charges()->pluck('type')->all())->toBe(['consulta']);
});

test('the sample is taken once billed, without charging again', function () {
    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$this->order->id}/muestra")
        ->assertSessionHasErrors(['order' => 'Factura la orden antes de tomar la muestra.']);

    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$this->order->id}/facturar");
    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$this->order->id}/muestra")->assertSessionHasNoErrors();

    expect($this->order->fresh()->status)->toBe('muestra')
        ->and(AccountCharge::where('type', 'laboratorio')->count())->toBe(2)
        ->and(LabResult::count())->toBeGreaterThan(0);
});

test('it is billed only once, and a cancelled order is not', function () {
    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$this->order->id}/facturar");
    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$this->order->id}/facturar")->assertSessionHasErrors(['order']);
    expect(Invoice::count())->toBe(1);

    // Billed: it is not cancelled from Consulta (the invoice is voided in Caja)
    $this->actingAs($this->medico)
        ->post("/laboratorio/ordenes/{$this->order->id}/cancelar", ['reason' => 'Se lo hará afuera'])
        ->assertSessionHasErrors();
    expect($this->order->fresh()->status)->toBe('facturada');
});

test('only the lab bills', function () {
    $caja = User::factory()->create();
    $caja->assignRole('caja');
    $this->actingAs($caja)->post("/laboratorio/ordenes/{$this->order->id}/facturar")->assertForbidden();
    // Whoever does not see the lab nor caja does not print its invoices
    $enfermera = User::factory()->create();
    $enfermera->assignRole('enfermeria');
    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$this->order->id}/facturar");
    $this->actingAs($enfermera)->get('/facturacion/facturas/'.Invoice::sole()->id.'/imprimir')->assertForbidden();
});

test('an emergency order goes straight to the sample and is charged to the stay, as before', function () {
    $emergency = app(AdmitToEmergency::class)->handle(
        Patient::factory()->create(), null, EmergencyCubicle::first()->id, $this->doctor->id, 'Dolor', $this->medico,
    );
    $this->actingAs($this->medico)
        ->post("/emergencia/{$emergency->id}/estudios", ['lab_test_ids' => [$this->glucosa->id]])
        ->assertSessionHasNoErrors();
    $order = LabOrder::where('emergency_id', $emergency->id)->sole();

    $this->actingAs($this->bio)->get('/laboratorio')->assertInertia(fn ($page) => $page
        ->where('orders', fn ($orders) => collect($orders)->firstWhere('id', $order->id)['needs_billing'] === false));
    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$order->id}/facturar")->assertSessionHasErrors(['order']);
    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$order->id}/muestra")->assertSessionHasNoErrors();

    expect(AccountCharge::where('account_id', $emergency->account_id)->where('type', 'laboratorio')->count())->toBe(1)
        ->and(Invoice::count())->toBe(0);
});

test('a billed order still waiting for the sample keeps showing in consulta the next days', function () {
    $this->actingAs($this->bio)->post("/laboratorio/ordenes/{$this->order->id}/facturar");
    $this->order->update(['ordered_at' => now()->subDays(2)]);

    $this->actingAs($this->medico)->get('/consulta')->assertInertia(fn ($page) => $page
        ->where('lab_orders.0.id', $this->order->id)
        ->where('lab_orders.0.status', 'facturada'));
});
