<?php

use App\Models\Account;
use App\Models\AccountCharge;
use App\Models\Doctor;
use App\Models\Emergency;
use App\Models\EmergencyApplication;
use App\Models\EmergencyCubicle;
use App\Models\InventoryItem;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * A medication or supply applied by mistake is corrected (quantity and
 * route) or voided with a reason while the account is not invoiced. The
 * warehouse and the charge follow; a voided one stays listed, marked.
 */
beforeEach(function () {
    $this->enfermera = User::factory()->create(['name' => 'Lic. Yaniris Cabrera']);
    $this->enfermera->assignRole('enfermeria');
    Doctor::factory()->create(['specialty_id' => Specialty::factory()->create()->id, 'is_active' => true]);
    $this->actingAs($this->enfermera)->post('/emergencia/ingreso', [
        'patient_id' => Patient::factory()->create()->id,
        'cubicle_id' => EmergencyCubicle::where('name', 'Cub. 1')->value('id'),
        'doctor_id' => Doctor::value('id'),
        'reason' => 'Dolor abdominal.',
    ])->assertSessionHasNoErrors();
    $this->emergency = Emergency::first();
    $this->dipirona = InventoryItem::create(['code' => 'MED-001', 'name' => 'Dipirona 1 g/2 ml', 'kind' => 'medicamento', 'price' => 15000, 'stock' => 10, 'min_stock' => 2]);

    $this->actingAs($this->enfermera)->post("/emergencia/{$this->emergency->id}/aplicaciones", [
        'kind' => 'medicamento', 'items' => [['inventory_item_id' => $this->dipirona->id, 'quantity' => 2, 'route' => 'IV']],
    ])->assertSessionHasNoErrors();
    $this->application = EmergencyApplication::sole();
    $this->url = "/emergencia/{$this->emergency->id}/aplicaciones/{$this->application->id}";
});

function dipironaCharge(): AccountCharge
{
    return AccountCharge::where('source_type', EmergencyApplication::class)->sole();
}

test('the quantity and route are corrected; warehouse and charge follow', function () {
    $this->actingAs($this->enfermera)->put($this->url, ['quantity' => 3, 'route' => 'IM'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Dipirona 1 g/2 ml corregido: 3 · IM.');

    expect($this->application->fresh())
        ->quantity->toBe(3)->route->toBe('IM')->total->toBe(45000)->stock_left->toBe(7)
        ->and($this->dipirona->fresh()->stock)->toBe(7)
        ->and(dipironaCharge())->quantity->toBe(3)->total->toBe(45000);

    $this->actingAs($this->enfermera)->put($this->url, ['quantity' => 1, 'route' => 'IM'])->assertSessionHasNoErrors();
    expect($this->dipirona->fresh()->stock)->toBe(9)
        ->and(dipironaCharge()->total)->toBe(15000);
});

test('a voided one goes back to the warehouse, loses its charge and stays marked with its reason', function () {
    $this->actingAs($this->enfermera)->post("{$this->url}/anular", ['reason' => 'Se registró en el paciente equivocado.'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Dipirona 1 g/2 ml anulado: volvió al almacén y se quitó el cargo.');

    $application = $this->application->fresh();
    expect($application->voided_at)->not->toBeNull()
        ->and($application->voided_by)->toBe($this->enfermera->id)
        ->and($application->void_reason)->toBe('Se registró en el paciente equivocado.')
        ->and($this->dipirona->fresh()->stock)->toBe(10)
        ->and(AccountCharge::where('source_type', EmergencyApplication::class)->exists())->toBeFalse();

    $this->actingAs($this->enfermera)->get("/emergencia/{$this->emergency->id}")
        ->assertInertia(fn ($page) => $page
            ->where('applications.0.voided', true)
            ->where('applications.0.void_reason', 'Se registró en el paciente equivocado.')
            ->where('applications.0.voided_by', 'Lic. Yaniris Cabrera')
            ->where('applications.0.can_edit', false));

    // Once voided it is not touched again
    $this->actingAs($this->enfermera)->put($this->url, ['quantity' => 1, 'route' => 'IV'])->assertSessionHasErrors(['application']);
    $this->actingAs($this->enfermera)->post("{$this->url}/anular", ['reason' => 'Otra vez'])->assertSessionHasErrors(['application']);
    expect($this->dipirona->fresh()->stock)->toBe(10);
});

test('one brought by the patient is corrected or voided without warehouse or charge', function () {
    $this->actingAs($this->enfermera)->post("/emergencia/{$this->emergency->id}/aplicaciones", [
        'kind' => 'medicamento', 'brought_by_patient' => true, 'description' => 'Salbutamol propio', 'quantity' => 1, 'route' => 'Inhalada',
    ])->assertSessionHasNoErrors();
    $own = EmergencyApplication::where('brought_by_patient', true)->sole();
    $url = "/emergencia/{$this->emergency->id}/aplicaciones/{$own->id}";

    $this->actingAs($this->enfermera)->put($url, ['quantity' => 2, 'route' => 'Inhalada'])->assertSessionHasNoErrors();
    expect($own->fresh())->quantity->toBe(2)->total->toBe(0);

    $this->actingAs($this->enfermera)->post("{$url}/anular", ['reason' => 'No se aplicó.'])->assertSessionHasNoErrors();
    expect($own->fresh()->voided_at)->not->toBeNull()
        ->and($this->dipirona->fresh()->stock)->toBe(8);
});

test('after discharge it can still be corrected, but not once the account is invoiced', function () {
    Account::whereKey($this->emergency->account_id)->update(['status' => 'pendiente_facturar']);
    $this->actingAs($this->enfermera)->put($this->url, ['quantity' => 1, 'route' => 'IV'])->assertSessionHasNoErrors();

    Account::whereKey($this->emergency->account_id)->update(['status' => 'facturada']);
    $this->actingAs($this->enfermera)->put($this->url, ['quantity' => 4, 'route' => 'IV'])
        ->assertSessionHasErrors(['application' => 'La cuenta ya se facturó: este cargo no se puede modificar.']);
    $this->actingAs($this->enfermera)->post("{$this->url}/anular", ['reason' => 'Error'])->assertSessionHasErrors(['application']);

    expect($this->application->fresh()->quantity)->toBe(1)
        ->and($this->dipirona->fresh()->stock)->toBe(9);
    $this->actingAs($this->enfermera)->get("/emergencia/{$this->emergency->id}")
        ->assertInertia(fn ($page) => $page->where('applications.0.can_edit', false));
});

test('the data is validated, and only the emergency that owns it', function () {
    $this->actingAs($this->enfermera)->put($this->url, ['quantity' => 0, 'route' => 'Nasal'])->assertSessionHasErrors(['quantity', 'route']);
    $this->actingAs($this->enfermera)->post("{$this->url}/anular", ['reason' => ''])->assertSessionHasErrors(['reason']);

    $doctor = Doctor::factory()->create(['specialty_id' => Specialty::value('id'), 'is_active' => true]);
    $this->actingAs($this->enfermera)->post('/emergencia/ingreso', [
        'patient_id' => Patient::factory()->create()->id,
        'cubicle_id' => EmergencyCubicle::where('name', 'Cub. 2')->value('id'),
        'doctor_id' => $doctor->id,
        'reason' => 'Fiebre.',
    ])->assertSessionHasNoErrors();
    $other = Emergency::latest('id')->first();
    $this->actingAs($this->enfermera)->put("/emergencia/{$other->id}/aplicaciones/{$this->application->id}", ['quantity' => 1, 'route' => 'IV'])->assertNotFound();

    $cajero = User::factory()->create();
    $cajero->assignRole('caja');
    $this->actingAs($cajero)->put($this->url, ['quantity' => 1, 'route' => 'IV'])->assertForbidden();

    expect($this->application->fresh()->quantity)->toBe(2);
});

test('the void columns migration rolls back', function () {
    $migration = require database_path('migrations/2026_12_26_100000_add_void_to_emergency_applications.php');
    $migration->down();
    expect(Schema::hasColumn('emergency_applications', 'voided_at'))->toBeFalse();
    $migration->up();
    expect(Schema::hasColumns('emergency_applications', ['voided_at', 'voided_by', 'void_reason']))->toBeTrue();
});
