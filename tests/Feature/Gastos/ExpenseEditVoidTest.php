<?php

use App\Actions\Caja\CashShiftSummary;
use App\Models\CashShift;
use App\Models\CashWithdrawal;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;

/**
 * A mistake is fixed the same day by whoever recorded it (or the
 * administrator); later, the administrator voids it with a reason. A voided
 * expense stays, marked, and stops counting; voiding a cash expense gives
 * the money back to its shift while that shift is open.
 */
beforeEach(function () {
    $this->admin = User::factory()->create(['name' => 'Ana Admin']);
    $this->admin->assignRole('administrador');
    $this->cajero = User::factory()->create(['name' => 'Kenia Marte']);
    $this->cajero->assignRole('caja');
    $this->otro = User::factory()->create();
    $this->otro->assignRole('caja');
    $this->limpieza = ExpenseCategory::where('name', 'Limpieza')->sole();
    $this->otros = ExpenseCategory::where('name', 'Otros')->sole();

    $this->actingAs($this->cajero)->post('/caja/turno', ['opening_amount' => 500000])->assertSessionHasNoErrors();
    $this->shift = CashShift::current();
});

function cashExpense(User $by, int $amount = 85000): Expense
{
    test()->actingAs($by)->post('/gastos', [
        'expense_category_id' => ExpenseCategory::where('name', 'Limpieza')->value('id'),
        'description' => 'Cloro', 'amount' => $amount, 'payment_method' => 'efectivo', 'payee' => 'Colmado',
    ])->assertSessionHasNoErrors();

    return Expense::latest('id')->first();
}

function editPayload(Expense $e, array $overrides = []): array
{
    return [
        'spent_on' => $e->spent_on->toDateString(),
        'expense_category_id' => $e->expense_category_id,
        'description' => $e->description,
        'amount' => $e->amount,
        'supplier_id' => $e->supplier_id,
        'payee' => $e->payee,
        'reference' => $e->reference,
        'note' => $e->note,
        ...$overrides,
    ];
}

test('whoever recorded it fixes it the same day; the amount of cash stays', function () {
    $e = cashExpense($this->cajero);

    $this->actingAs($this->cajero)->put("/gastos/{$e->id}", editPayload($e, [
        'expense_category_id' => $this->otros->id, 'description' => 'Cloro y jabón', 'reference' => 'F-12', 'amount' => 99999,
    ]))->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'Gasto actualizado.');

    $e->refresh();
    expect($e->expense_category_id)->toBe($this->otros->id)
        ->and($e->description)->toBe('Cloro y jabón')
        ->and($e->reference)->toBe('F-12')
        // Cash already left the register: void it and record it again
        ->and($e->amount)->toBe(85000)
        ->and(CashWithdrawal::sole()->amount)->toBe(85000);

    // Another cashier cannot
    $this->actingAs($this->otro)->put("/gastos/{$e->id}", editPayload($e, ['description' => 'x']))->assertForbidden();
});

test('the next day only the administrator can edit it', function () {
    $e = cashExpense($this->cajero);
    $this->travel(1)->days();

    $this->actingAs($this->cajero)->put("/gastos/{$e->id}", editPayload($e, ['description' => 'x']))->assertForbidden();
    $this->actingAs($this->admin)->put("/gastos/{$e->id}", editPayload($e, ['description' => 'Cloro (corregido)']))
        ->assertSessionHasNoErrors();
    expect($e->fresh()->description)->toBe('Cloro (corregido)');
});

test('the administrator also fixes the amount and date of a non-cash expense', function () {
    $this->actingAs($this->admin)->post('/gastos', [
        'spent_on' => today()->toDateString(), 'expense_category_id' => $this->otros->id,
        'description' => 'Internet', 'amount' => 300000, 'payment_method' => 'transferencia',
    ])->assertSessionHasNoErrors();
    $e = Expense::sole();

    $this->actingAs($this->admin)->put("/gastos/{$e->id}", editPayload($e, [
        'amount' => 350000, 'spent_on' => today()->subDays(2)->toDateString(),
    ]))->assertSessionHasNoErrors();

    expect($e->fresh()->amount)->toBe(350000)
        ->and($e->fresh()->spent_on->toDateString())->toBe(today()->subDays(2)->toDateString());
});

test('voiding a cash expense gives the money back to its open shift', function () {
    $e = cashExpense($this->cajero);
    expect(app(CashShiftSummary::class)->handle($this->shift)['expected_cash'])->toBe(415000);

    // Only the administrator voids, with a reason
    $this->actingAs($this->cajero)->post("/gastos/{$e->id}/anular", ['reason' => 'Error'])->assertForbidden();
    $this->actingAs($this->admin)->post("/gastos/{$e->id}/anular", ['reason' => ' '])->assertSessionHasErrors(['reason']);

    $this->actingAs($this->admin)->post("/gastos/{$e->id}/anular", ['reason' => 'Se registró dos veces'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gasto anulado.');

    $e->refresh();
    expect($e->voided_at)->not->toBeNull()
        ->and($e->voided_by)->toBe($this->admin->id)
        ->and($e->void_reason)->toBe('Se registró dos veces')
        ->and(CashWithdrawal::count())->toBe(0)
        ->and(app(CashShiftSummary::class)->handle($this->shift->fresh())['expected_cash'])->toBe(500000);

    // Voided: it stays in the list, marked, and does not count
    $this->actingAs($this->admin)->get('/gastos')
        ->assertInertia(fn ($page) => $page
            ->has('expenses', 1)
            ->where('expenses.0.voided', true)
            ->where('expenses.0.void_reason', 'Se registró dos veces')
            ->where('totals.total', 0));

    // Not twice, and not edited
    $this->actingAs($this->admin)->post("/gastos/{$e->id}/anular", ['reason' => 'Otra vez'])->assertSessionHasErrors(['expense']);
    $this->actingAs($this->admin)->put("/gastos/{$e->id}", editPayload($e, ['description' => 'x']))->assertSessionHasErrors(['expense']);
});

test('a cash expense of a closed shift is not voided: it would change a closed count', function () {
    $e = cashExpense($this->cajero);
    $this->shift->update(['status' => 'cerrado', 'closed_at' => now()]);

    $this->actingAs($this->admin)->post("/gastos/{$e->id}/anular", ['reason' => 'Error'])
        ->assertSessionHasErrors(['expense' => 'El turno de caja de este gasto ya se cerró: no se puede anular.']);
    expect($e->fresh()->voided_at)->toBeNull();
});

test('the list says what each user can do with each expense', function () {
    $mine = cashExpense($this->cajero);

    $this->actingAs($this->cajero)->get('/gastos')
        ->assertInertia(fn ($page) => $page
            ->where('expenses.0.can_edit', true)
            ->where('expenses.0.can_void', false)
            ->where('expenses.0.amount_editable', false)
            ->where('expenses.0.category_id', $this->limpieza->id));
    $this->actingAs($this->otro)->get('/gastos')
        ->assertInertia(fn ($page) => $page->where('expenses.0.can_edit', false));
    $this->actingAs($this->admin)->get('/gastos')
        ->assertInertia(fn ($page) => $page->where('expenses.0.can_edit', true)->where('expenses.0.can_void', true));
});
