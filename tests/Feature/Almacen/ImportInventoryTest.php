<?php

use App\Models\InventoryAdjustment;
use App\Models\InventoryItem;
use App\Models\User;

/**
 * cemerog:import-inventory: the inventory of the clinic's previous system
 * (database/data/inventario-inicial.csv) loads into Almacén once, as it
 * was; the clinic corrects it afterwards in the app.
 */
beforeEach(function () {
    $this->admin = User::factory()->create(['username' => 'admin']);
    $this->admin->assignRole('administrador');
});

function inventoryCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'inv').'.csv';
    $f = fopen($path, 'w');
    fputcsv($f, ['nombre', 'tipo', 'precio', 'cantidad', 'costo']);
    foreach ($rows as $row) {
        fputcsv($f, $row);
    }
    fclose($f);

    return $path;
}

test('it creates each product with its code, price, cost and initial stock', function () {
    $csv = inventoryCsv([
        ['Adrenalina Ampolla', 'medicamento', '150.00', '112', '30.00'],
        ['Jeringa 10 CC', 'insumo', '25.50', '0', '0.00'],
        ['Acido Ascorbico Ampolla (Vitamina C)', 'medicamento', '150.00', '-1', '60.00'],
    ]);

    $this->artisan('cemerog:import-inventory', ['file' => $csv])
        ->expectsOutputToContain('Productos creados: 3')
        ->assertSuccessful();

    $adrenalina = InventoryItem::where('name', 'Adrenalina Ampolla')->sole();
    expect($adrenalina->code)->toBe('MED-001')
        ->and($adrenalina->kind)->toBe('medicamento')
        ->and($adrenalina->price)->toBe(15000)
        ->and($adrenalina->cost)->toBe(3000)
        ->and($adrenalina->stock)->toBe(112)
        ->and($adrenalina->is_active)->toBeTrue();

    $jeringa = InventoryItem::where('name', 'Jeringa 10 CC')->sole();
    expect($jeringa->code)->toBe('INS-001')
        ->and($jeringa->price)->toBe(2550)
        // A cost of 0 in the old system is an unknown cost
        ->and($jeringa->cost)->toBeNull()
        ->and($jeringa->stock)->toBe(0);

    // As it was, even a negative stock: the clinic corrects it
    expect(InventoryItem::where('code', 'MED-002')->sole()->stock)->toBe(-1);

    // The initial stock leaves a trace, as a count
    $trace = InventoryAdjustment::where('inventory_item_id', $adrenalina->id)->sole();
    expect($trace->reason)->toBe('conteo')
        ->and($trace->stock_before)->toBe(0)
        ->and($trace->quantity)->toBe(112)
        ->and($trace->note)->toBe('Inventario inicial importado del sistema anterior')
        ->and($trace->created_by)->toBe($this->admin->id)
        // Nothing to trace for a product with no stock
        ->and(InventoryAdjustment::where('inventory_item_id', $jeringa->id)->exists())->toBeFalse();
});

test('running it again does not duplicate products', function () {
    $csv = inventoryCsv([['Adrenalina Ampolla', 'medicamento', '150.00', '112', '30.00']]);
    $this->artisan('cemerog:import-inventory', ['file' => $csv])->assertSuccessful();

    // Same name with other spacing or case: already there
    $again = inventoryCsv([
        ['ADRENALINA  ampolla', 'medicamento', '999.00', '5', '1.00'],
        ['Atropina Ampolla', 'medicamento', '40.00', '24', '10.00'],
    ]);
    $this->artisan('cemerog:import-inventory', ['file' => $again])
        ->expectsOutputToContain('Productos creados: 1')
        ->expectsOutputToContain('Ya existían: 1')
        ->assertSuccessful();

    expect(InventoryItem::count())->toBe(2)
        ->and(InventoryItem::where('code', 'MED-001')->sole()->price)->toBe(15000);
});

test('a dry run says what it would do and saves nothing', function () {
    $csv = inventoryCsv([['Adrenalina Ampolla', 'medicamento', '150.00', '112', '30.00']]);

    $this->artisan('cemerog:import-inventory', ['file' => $csv, '--dry-run' => true])
        ->expectsOutputToContain('Simulación')
        ->expectsOutputToContain('Productos creados: 1')
        ->assertSuccessful();

    expect(InventoryItem::count())->toBe(0)
        ->and(InventoryAdjustment::count())->toBe(0);
});

test('it lists what the clinic should review', function () {
    $csv = inventoryCsv([
        ['Lancetas caja 100/1', 'insumo', '0.00', '10', '225.00'],
        ['Lidocaina Inyectable', 'medicamento', '30.00', '8546', '100.00'],
        ['Acido Ascorbico Ampolla', 'medicamento', '150.00', '-1', '60.00'],
        ['JERINGA 1 CC', 'insumo', '25.00', '9426', '0.00'],
    ]);

    $this->artisan('cemerog:import-inventory', ['file' => $csv])
        ->expectsOutputToContain('Precio 0')
        ->expectsOutputToContain('Lancetas caja 100/1')
        ->expectsOutputToContain('Precio menor que el costo')
        ->expectsOutputToContain('Lidocaina Inyectable')
        ->expectsOutputToContain('Existencia negativa')
        ->expectsOutputToContain('Sin costo')
        ->assertSuccessful();
});

test('a malformed file loads nothing', function () {
    $csv = inventoryCsv([
        ['Adrenalina Ampolla', 'medicamento', '150.00', '112', '30.00'],
        ['Algo', 'otro tipo', 'abc', '1', '1.00'],
    ]);

    $this->artisan('cemerog:import-inventory', ['file' => $csv])
        ->expectsOutputToContain('Línea 3')
        ->assertFailed();

    expect(InventoryItem::count())->toBe(0);

    $this->artisan('cemerog:import-inventory', ['file' => '/no/existe.csv'])->assertFailed();
});

test('the file of the clinic is in the repository and loads', function () {
    $this->artisan('cemerog:import-inventory', ['--dry-run' => true])
        ->expectsOutputToContain('Productos creados: 418')
        ->assertSuccessful();
});
