<?php

use App\Actions\Caja\CashShiftSummary;
use App\Models\CashShift;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Venta de medicamentos: secretaria, caja or the administrator sells
 * medicines from the warehouse to whoever comes to the counter, and charges
 * them right away from their own open cash shift. The stock goes down; the
 * sale is an invoice of the «Farmacia» area, paid, with its receipt. Voiding
 * it (after voiding its payment) brings the stock back.
 */
beforeEach(function () {
    $this->secretaria = User::factory()->create(['name' => 'Rosa Secretaria']);
    $this->secretaria->assignRole('secretaria');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('administrador');

    $this->amoxi = InventoryItem::create(['code' => 'MED-001', 'name' => 'Amoxicilina 500 mg', 'presentation' => 'Cápsula', 'kind' => 'medicamento', 'price' => 2500, 'stock' => 40, 'min_stock' => 5]);
    $this->acetaminofen = InventoryItem::create(['code' => 'MED-002', 'name' => 'Acetaminofén 500 mg', 'kind' => 'medicamento', 'price' => 1000, 'stock' => 3, 'min_stock' => 0]);
    $this->gasa = InventoryItem::create(['code' => 'INS-001', 'name' => 'Gasa estéril', 'kind' => 'insumo', 'price' => 500, 'stock' => 100, 'min_stock' => 0]);
    $this->vencido = InventoryItem::create(['code' => 'MED-003', 'name' => 'Jarabe vencido', 'kind' => 'medicamento', 'price' => 30000, 'stock' => 10, 'min_stock' => 0, 'expires_on' => today()->subDay()]);
});

function openOwnShift(User $user, int $amount = 500000): CashShift
{
    test()->actingAs($user)->post('/caja/turno', ['opening_amount' => $amount])->assertSessionHasNoErrors();

    return CashShift::current();
}

function sale(array $items, array $extra = []): array
{
    return [
        'items' => $items,
        'payments' => [['method' => 'efectivo', 'amount' => array_sum(array_map(fn ($i) => InventoryItem::find($i['id'])->price * $i['quantity'], $items)), 'cash_received' => 100000]],
        ...$extra,
    ];
}

test('a medicine is sold and charged right away from the own shift', function () {
    $shift = openOwnShift($this->secretaria);

    $response = $this->actingAs($this->secretaria)
        ->post('/farmacia/ventas', sale(
            [['id' => $this->amoxi->id, 'quantity' => 21], ['id' => $this->acetaminofen->id, 'quantity' => 2]],
            ['buyer' => '  Juan Pérez '],
        ))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Venta cobrada: RD$545.00. Devuelta: RD$455.00.');

    expect($this->amoxi->fresh()->stock)->toBe(19)
        ->and($this->acetaminofen->fresh()->stock)->toBe(1);

    $invoice = Invoice::with('lines')->sole();
    expect($invoice->status)->toBe('pagada')
        ->and($invoice->total)->toBe(54500)
        ->and($invoice->lines->pluck('type')->unique()->all())->toBe(['farmacia'])
        ->and($invoice->lines->pluck('description')->all())->toBe(['Amoxicilina 500 mg · Cápsula', 'Acetaminofén 500 mg'])
        ->and($invoice->lines->pluck('quantity')->all())->toBe([21, 2])
        ->and($invoice->patient->full_name)->toBe('Juan Pérez')
        ->and($invoice->patient->is_walk_in)->toBeTrue();

    // The money is in the shift: the cash count expects it
    $receipt = Receipt::sole();
    expect($receipt->cash_shift_id)->toBe($shift->id)
        ->and(app(CashShiftSummary::class)->handle($shift)['expected_cash'])->toBe(500000 + 54500);

    // The page offers to print the receipt right away
    $response->assertSessionHas('inertia.flash_data.receipt.id', $receipt->id);
});

test('without a name it is a counter sale, and it can be paid by card', function () {
    openOwnShift($this->secretaria);

    $this->actingAs($this->secretaria)->post('/farmacia/ventas', [
        'items' => [['id' => $this->amoxi->id, 'quantity' => 1]],
        'payments' => [['method' => 'tarjeta', 'amount' => 2500]],
    ])->assertSessionHasNoErrors();

    expect(Invoice::sole()->patient->full_name)->toBe('Venta de mostrador')
        ->and(Patient::registered()->count())->toBe(0);
});

test('only medicines with stock, not expired, paid in full', function () {
    openOwnShift($this->secretaria);
    $post = fn (array $data) => $this->actingAs($this->secretaria)->post('/farmacia/ventas', $data);

    $post(sale([['id' => $this->acetaminofen->id, 'quantity' => 4]]))
        ->assertSessionHasErrors(['items.0.quantity' => 'Solo hay 3 de Acetaminofén 500 mg.']);
    $post(sale([['id' => $this->gasa->id, 'quantity' => 1]]))->assertSessionHasErrors(['items.0.id']);
    $post(sale([['id' => $this->vencido->id, 'quantity' => 1]]))
        ->assertSessionHasErrors(['items.0.id' => 'Jarabe vencido está vencido: no se puede vender.']);
    $post(['items' => [], 'payments' => []])->assertSessionHasErrors(['items']);
    $post(sale([['id' => $this->amoxi->id, 'quantity' => 2]], ['payments' => [['method' => 'efectivo', 'amount' => 2500, 'cash_received' => 2500]]]))
        ->assertSessionHasErrors(['payments' => 'Se cobra completo: el total es RD$50.00.']);

    $this->amoxi->update(['is_active' => false]);
    $post(sale([['id' => $this->amoxi->id, 'quantity' => 1]]))->assertSessionHasErrors(['items.0.id']);

    expect(Invoice::count())->toBe(0)
        ->and(Patient::count())->toBe(0)
        ->and($this->acetaminofen->fresh()->stock)->toBe(3);
});

test('it needs the own shift open, and nothing is left half done', function () {
    $this->actingAs($this->secretaria)->post('/farmacia/ventas', sale([['id' => $this->amoxi->id, 'quantity' => 1]]))
        ->assertSessionHasErrors(['shift' => 'Abre un turno de caja para cobrar.']);

    openOwnShift($this->admin);
    $this->actingAs($this->secretaria)->post('/farmacia/ventas', sale([['id' => $this->amoxi->id, 'quantity' => 1]]))
        ->assertSessionHasErrors(['shift']);

    expect($this->amoxi->fresh()->stock)->toBe(40)
        ->and(Invoice::count())->toBe(0)
        ->and(Patient::count())->toBe(0);
});

test('who can sell', function () {
    foreach (['secretaria', 'caja', 'administrador'] as $role) {
        expect(User::factory()->create()->assignRole($role)->can('farmacia.vender'))->toBeTrue();
    }
    $medico = User::factory()->create()->assignRole('medico');
    $this->actingAs($medico)->post('/farmacia/ventas', sale([['id' => $this->amoxi->id, 'quantity' => 1]]))->assertForbidden();
    $this->actingAs($medico)->getJson('/farmacia/productos?q=amox')->assertForbidden();
});

test('the products to sell: active medicines with stock, by name or code', function () {
    InventoryItem::create(['code' => 'MED-004', 'name' => 'Amoxicilina suspensión', 'kind' => 'medicamento', 'price' => 35000, 'stock' => 0, 'min_stock' => 0]);

    $found = $this->actingAs($this->secretaria)->getJson('/farmacia/productos?q=amox')->assertOk()->json();
    expect($found)->toBe([[
        'id' => $this->amoxi->id, 'code' => 'MED-001', 'name' => 'Amoxicilina 500 mg', 'presentation' => 'Cápsula',
        'price' => 2500, 'stock' => 40, 'expires_on' => null,
    ]]);
    expect($this->actingAs($this->secretaria)->getJson('/farmacia/productos?q=MED-002')->json('0.name'))->toBe('Acetaminofén 500 mg')
        ->and($this->actingAs($this->secretaria)->getJson('/farmacia/productos?q=gasa')->json())->toBe([])
        ->and($this->actingAs($this->secretaria)->getJson('/farmacia/productos?q=jarabe')->json())->toBe([]);
});

test('voiding the sale brings the stock back', function () {
    openOwnShift($this->admin);
    $this->actingAs($this->admin)->post('/farmacia/ventas', sale([['id' => $this->amoxi->id, 'quantity' => 5]]));
    $invoice = Invoice::sole();
    expect($this->amoxi->fresh()->stock)->toBe(35);

    $this->actingAs($this->admin)->post('/facturacion/recibos/'.Receipt::sole()->id.'/anular', ['void_reason' => 'Devolvió el medicamento'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post("/facturacion/facturas/{$invoice->id}/anular", ['void_reason' => 'Devolvió el medicamento'])->assertSessionHasNoErrors();

    expect($invoice->fresh()->status)->toBe('anulada')
        ->and($invoice->account->fresh()->status)->toBe('anulada')
        ->and($this->amoxi->fresh()->stock)->toBe(40);
});

test('the sales are the «Farmacia» area of Facturas', function () {
    openOwnShift($this->secretaria);
    $this->actingAs($this->secretaria)->post('/farmacia/ventas', sale([['id' => $this->amoxi->id, 'quantity' => 1]]));

    $this->actingAs($this->secretaria)->get('/facturas?area=Farmacia&estado=todas')
        ->assertInertia(fn ($page) => $page->has('invoices.data', 1));
});

test('a sale has no sex: the column takes null, and the migration reverts', function () {
    $migration = require database_path('migrations/2026_12_23_100000_make_patient_sex_nullable.php');
    $migration->down();
    $migration->up();
    expect(collect(Schema::getColumns('patients'))->firstWhere('name', 'sex')['nullable'])->toBeTrue();
});
