<?php

use App\Models\CashShift;
use App\Models\CashWithdrawal;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: what the clinic spends (light, salaries, cleaning…), by category
 * and payment method. Cash paid from the register is a withdrawal of the
 * open shift, so the cash count already includes it.
 */
beforeEach(function () {
    $this->admin = User::factory()->create(['name' => 'Ana Admin']);
    $this->admin->assignRole('administrador');
    $this->cajero = User::factory()->create(['name' => 'Kenia Marte']);
    $this->cajero->assignRole('caja');
    $this->medico = User::factory()->create();
    $this->medico->assignRole('medico');
    $this->luz = ExpenseCategory::where('name', 'Servicios (luz, agua, teléfono, internet)')->sole();
    $this->limpieza = ExpenseCategory::where('name', 'Limpieza')->sole();
});

function openShiftFor(User $user, int $amount = 500000): CashShift
{
    test()->actingAs($user)->post('/caja/turno', ['opening_amount' => $amount])->assertSessionHasNoErrors();

    return CashShift::current();
}

function expensePayload(array $overrides = []): array
{
    return [
        'spent_on' => today()->toDateString(),
        'expense_category_id' => ExpenseCategory::where('name', 'Limpieza')->value('id'),
        'description' => 'Cloro y desinfectante',
        'amount' => 85000,
        'payment_method' => 'efectivo',
        'supplier_id' => null,
        'payee' => 'Colmado La Esquina',
        'reference' => null,
        'note' => null,
        ...$overrides,
    ];
}

test('the initial categories come with the module', function () {
    expect(ExpenseCategory::orderBy('position')->pluck('name')->all())->toBe([
        'Nómina', 'Alquiler', 'Servicios (luz, agua, teléfono, internet)', 'Mantenimiento y reparaciones',
        'Limpieza', 'Material de oficina', 'Combustible y transporte', 'Honorarios', 'Publicidad', 'Otros',
    ]);
});

test('the administrator, caja and the secretary see Gastos; a doctor does not', function () {
    $this->actingAs($this->admin)->get('/gastos')->assertOk()
        ->assertInertia(fn ($page) => $page->component('gastos/index')->where('can_manage', true));
    $this->actingAs($this->cajero)->get('/gastos')->assertOk()
        ->assertInertia(fn ($page) => $page->where('can_manage', false));

    $secretaria = User::factory()->create();
    $secretaria->assignRole('secretaria');
    $this->actingAs($secretaria)->get('/gastos')->assertOk();

    $this->actingAs($this->medico)->get('/gastos')->assertForbidden();
});

test('a cash expense is a withdrawal of the open shift', function () {
    $shift = openShiftFor($this->cajero);

    $this->actingAs($this->cajero)->post('/gastos', expensePayload())
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Gasto de RD$850.00 registrado.');

    $expense = Expense::sole();
    expect($expense->amount)->toBe(85000)
        ->and($expense->expense_category_id)->toBe($this->limpieza->id)
        ->and($expense->payment_method)->toBe('efectivo')
        ->and($expense->payee)->toBe('Colmado La Esquina')
        ->and($expense->created_by)->toBe($this->cajero->id);

    $withdrawal = CashWithdrawal::sole();
    expect($expense->cash_withdrawal_id)->toBe($withdrawal->id)
        ->and($withdrawal->cash_shift_id)->toBe($shift->id)
        ->and($withdrawal->amount)->toBe(85000)
        ->and($withdrawal->reason)->toBe('Gasto · Limpieza · Cloro y desinfectante');
});

test('a cash expense needs an open shift of the user and enough cash', function () {
    $this->actingAs($this->cajero)->post('/gastos', expensePayload())
        ->assertSessionHasErrors(['payment_method' => 'No hay un turno de caja abierto para pagar en efectivo.']);

    openShiftFor($this->cajero, 50000);
    $this->actingAs($this->cajero)->post('/gastos', expensePayload())
        ->assertSessionHasErrors(['amount']);

    // Another cashier's shift is not theirs
    $other = User::factory()->create();
    $other->assignRole('caja');
    $this->actingAs($other)->post('/gastos', expensePayload(['amount' => 1000]))
        ->assertSessionHasErrors(['payment_method']);

    expect(Expense::count())->toBe(0)->and(CashWithdrawal::count())->toBe(0);
});

test('the administrator records an expense paid by transfer, of another day, to a supplier', function () {
    $supplier = Supplier::create(['name' => 'Edesur', 'is_active' => true]);

    $this->actingAs($this->admin)->post('/gastos', expensePayload([
        'spent_on' => today()->subDays(3)->toDateString(),
        'expense_category_id' => $this->luz->id,
        'description' => 'Factura de luz de diciembre',
        'amount' => 1250000,
        'payment_method' => 'transferencia',
        'supplier_id' => $supplier->id,
        'payee' => null,
        'reference' => 'TRF-88213',
    ]))->assertSessionHasNoErrors();

    $expense = Expense::sole();
    expect($expense->spent_on->toDateString())->toBe(today()->subDays(3)->toDateString())
        ->and($expense->supplier_id)->toBe($supplier->id)
        ->and($expense->reference)->toBe('TRF-88213')
        ->and($expense->cash_withdrawal_id)->toBeNull()
        ->and(CashWithdrawal::count())->toBe(0);
});

test('caja only records cash, and a cash expense is of today whatever date comes', function () {
    openShiftFor($this->cajero);

    $this->actingAs($this->cajero)->post('/gastos', expensePayload(['payment_method' => 'transferencia']))
        ->assertSessionHasErrors(['payment_method']);
    expect(Expense::count())->toBe(0);

    // The money leaves the register now: the server's today, not the browser's
    $this->actingAs($this->cajero)->post('/gastos', expensePayload(['spent_on' => today()->subDay()->toDateString()]))
        ->assertSessionHasNoErrors();
    $this->actingAs($this->cajero)->post('/gastos', expensePayload(['spent_on' => null, 'amount' => 1000]))
        ->assertSessionHasNoErrors();
    expect(Expense::pluck('spent_on')->map->toDateString()->unique()->all())->toBe([today()->toDateString()]);
});

test('the expense needs category, description, amount and a known payment method', function () {
    $this->actingAs($this->admin)->post('/gastos', expensePayload([
        'expense_category_id' => null, 'description' => ' ', 'amount' => 0, 'payment_method' => 'bitcoin',
    ]))->assertSessionHasErrors(['expense_category_id', 'description', 'amount', 'payment_method']);

    $this->actingAs($this->admin)->post('/gastos', expensePayload(['spent_on' => today()->addDay()->toDateString()]))
        ->assertSessionHasErrors(['spent_on']);
});

test('the list filters by dates, category, method and text, with totals', function () {
    $make = fn (array $a) => Expense::create([
        'spent_on' => today()->toDateString(), 'expense_category_id' => $this->limpieza->id, 'description' => 'x',
        'amount' => 1000, 'payment_method' => 'transferencia', 'created_by' => $this->admin->id, ...$a,
    ]);
    $make(['description' => 'Cloro', 'amount' => 50000, 'payment_method' => 'efectivo']);
    $make(['description' => 'Luz diciembre', 'amount' => 1200000, 'expense_category_id' => $this->luz->id, 'reference' => 'TRF-1']);
    $make(['description' => 'Luz noviembre', 'amount' => 1100000, 'expense_category_id' => $this->luz->id, 'spent_on' => today()->subMonth()->toDateString()]);

    // Default: this month
    $this->actingAs($this->admin)->get('/gastos')
        ->assertInertia(fn ($page) => $page
            ->has('expenses', 2)
            ->where('expenses.0.description', 'Luz diciembre')
            ->where('expenses.0.category', 'Servicios (luz, agua, teléfono, internet)')
            ->where('expenses.0.payment_method', 'transferencia')
            ->where('totals.total', 1250000)
            ->where('totals.by_method.efectivo', 50000)
            ->where('totals.by_method.transferencia', 1200000)
            ->where('filters.desde', today()->startOfMonth()->toDateString())
            ->where('today', today()->toDateString()));

    $this->actingAs($this->admin)->get('/gastos?'.http_build_query([
        'desde' => today()->subMonths(2)->toDateString(), 'hasta' => today()->toDateString(),
        'categoria' => $this->luz->id, 'q' => 'luz',
    ]))->assertInertia(fn ($page) => $page->has('expenses', 2)->where('totals.total', 2300000));

    $this->actingAs($this->admin)->get('/gastos?metodo=efectivo')
        ->assertInertia(fn ($page) => $page->has('expenses', 1)->where('expenses.0.description', 'Cloro'));

    $this->actingAs($this->admin)->get('/gastos?q=TRF-1')
        ->assertInertia(fn ($page) => $page->has('expenses', 1));
});

test('the administrator manages the categories; one in use is not deleted', function () {
    $this->actingAs($this->admin)->post('/gastos/categorias', ['name' => 'Seguridad'])->assertSessionHasNoErrors();
    $seguridad = ExpenseCategory::where('name', 'Seguridad')->sole();
    expect($seguridad->position)->toBe(11);

    $this->actingAs($this->admin)->put("/gastos/categorias/{$seguridad->id}", ['name' => 'Vigilancia'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post("/gastos/categorias/{$seguridad->id}/mover", ['direction' => 'up'])->assertSessionHasNoErrors();
    expect($seguridad->fresh()->name)->toBe('Vigilancia')->and($seguridad->fresh()->position)->toBe(10);

    Expense::create(['spent_on' => today(), 'expense_category_id' => $seguridad->id, 'description' => 'x', 'amount' => 1, 'payment_method' => 'cheque', 'created_by' => $this->admin->id]);
    $this->actingAs($this->admin)->delete("/gastos/categorias/{$seguridad->id}")->assertSessionHasErrors(['category']);
    $this->actingAs($this->admin)->delete("/gastos/categorias/{$this->luz->id}")->assertSessionHasNoErrors();
    expect(ExpenseCategory::find($this->luz->id))->toBeNull();

    // Caja does not manage them
    $this->actingAs($this->cajero)->post('/gastos/categorias', ['name' => 'Otra'])->assertForbidden();
});

test('the expenses migration can be rolled back', function () {
    $path = 'database/migrations/2026_12_22_100000_create_expenses_tables.php';

    $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
    expect(Schema::hasTable('expenses'))->toBeFalse()->and(Schema::hasTable('expense_categories'))->toBeFalse();

    $this->artisan('migrate', ['--path' => $path, '--force' => true])->assertSuccessful();
    expect(Schema::hasTable('expenses'))->toBeTrue()->and(ExpenseCategory::count())->toBe(10);
});
