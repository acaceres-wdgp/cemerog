<?php

use App\Models\AccountCharge;
use App\Models\Doctor;
use App\Models\Emergency;
use App\Models\EmergencyApplication;
use App\Models\EmergencyCubicle;
use App\Models\InventoryItem;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\User;

/**
 * Aplicar medicamentos: several medicines (or supplies) of the warehouse
 * are applied at once, each with its quantity and route. Each one is
 * discounted and charged to the account as when they were applied one by
 * one; it is all or nothing.
 */
beforeEach(function () {
    $this->enfermera = User::factory()->create();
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
    $this->ranitidina = InventoryItem::create(['code' => 'MED-002', 'name' => 'Ranitidina 50 mg', 'kind' => 'medicamento', 'price' => 12000, 'stock' => 5, 'min_stock' => 1]);
    $this->gasa = InventoryItem::create(['code' => 'INS-001', 'name' => 'Gasa estéril', 'kind' => 'insumo', 'price' => 2500, 'stock' => 50, 'min_stock' => 5]);
});

test('several medicines are applied at once, each with its quantity and route', function () {
    $this->actingAs($this->enfermera)->post("/emergencia/{$this->emergency->id}/aplicaciones", [
        'kind' => 'medicamento',
        'items' => [
            ['inventory_item_id' => $this->dipirona->id, 'quantity' => 2, 'route' => 'IV'],
            ['inventory_item_id' => $this->ranitidina->id, 'quantity' => 1, 'route' => 'IM'],
        ],
    ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', '2 medicamentos aplicados y cargados a la cuenta: RD$420.00.');

    expect($this->dipirona->fresh()->stock)->toBe(8)
        ->and($this->ranitidina->fresh()->stock)->toBe(4)
        ->and(EmergencyApplication::orderBy('id')->get(['description', 'quantity', 'route'])->toArray())->toBe([
            ['description' => 'Dipirona 1 g/2 ml', 'quantity' => 2, 'route' => 'IV'],
            ['description' => 'Ranitidina 50 mg', 'quantity' => 1, 'route' => 'IM'],
        ])
        ->and(AccountCharge::where('account_id', $this->emergency->account_id)->where('type', 'medicamento')->sum('total'))->toEqual(42000);
});

test('supplies too, without a route', function () {
    $this->actingAs($this->enfermera)->post("/emergencia/{$this->emergency->id}/aplicaciones", [
        'kind' => 'insumo',
        'items' => [['inventory_item_id' => $this->gasa->id, 'quantity' => 4, 'route' => 'IV']],
    ])->assertSessionHasNoErrors();

    expect(EmergencyApplication::sole()->route)->toBeNull()
        ->and($this->gasa->fresh()->stock)->toBe(46);
});

test('all or nothing: an item of another kind or repeated stops all', function () {
    $post = fn (array $items) => $this->actingAs($this->enfermera)
        ->post("/emergencia/{$this->emergency->id}/aplicaciones", ['kind' => 'medicamento', 'items' => $items]);

    $post([
        ['inventory_item_id' => $this->dipirona->id, 'quantity' => 1],
        ['inventory_item_id' => $this->gasa->id, 'quantity' => 1],
    ])->assertSessionHasErrors(['items.1.inventory_item_id']);
    $post([
        ['inventory_item_id' => $this->dipirona->id, 'quantity' => 1],
        ['inventory_item_id' => $this->dipirona->id, 'quantity' => 2],
    ])->assertSessionHasErrors(['items.1.inventory_item_id']);
    $post([['inventory_item_id' => $this->dipirona->id, 'quantity' => 0]])->assertSessionHasErrors(['items.0.quantity']);
    $post([])->assertSessionHasErrors(['items']);

    expect(EmergencyApplication::count())->toBe(0)
        ->and($this->dipirona->fresh()->stock)->toBe(10);
});
