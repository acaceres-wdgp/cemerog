<?php

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Caja › Gastos: how much went to each category, month by month, in the
 * period; and the period exported to Excel (the list and that summary).
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00:00', 'America/Santo_Domingo'));
    $this->admin = User::factory()->create(['name' => 'Ana Admin']);
    $this->admin->assignRole('administrador');
    $this->cajero = User::factory()->create();
    $this->cajero->assignRole('caja');
    $this->medico = User::factory()->create();
    $this->medico->assignRole('medico');
});

function reportExpense(string $day, string $category, int $amount, array $attributes = []): Expense
{
    return Expense::create([
        'spent_on' => $day,
        'expense_category_id' => ExpenseCategory::where('name', $category)->value('id'),
        'description' => "{$category} {$day}",
        'amount' => $amount,
        'payment_method' => 'transferencia',
        'created_by' => User::role('administrador')->value('id'),
        ...$attributes,
    ]);
}

/** @return array<string, list<list<mixed>>> the rows of each sheet, by name */
function expenseSheets(string $content): array
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $content);
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }
    $reader->close();
    unlink($path);

    return $sheets;
}

test('the summary adds each category month by month, without the voided ones', function () {
    reportExpense('2026-11-05', 'Nómina', 5000000);
    reportExpense('2026-11-20', 'Limpieza', 85000);
    reportExpense('2026-12-03', 'Limpieza', 15000);
    reportExpense('2026-12-10', 'Limpieza', 99999, ['voided_at' => now(), 'void_reason' => 'Duplicado']);
    reportExpense('2026-10-31', 'Nómina', 5000000); // outside the period

    $this->actingAs($this->admin)->get('/gastos?desde=2026-11-01&hasta=2026-12-21')
        ->assertInertia(fn ($page) => $page
            ->where('summary.months', ['2026-11', '2026-12'])
            // In the order of the categories, only those with expenses
            ->where('summary.rows', [
                ['category' => 'Nómina', 'by_month' => ['2026-11' => 5000000, '2026-12' => 0], 'total' => 5000000],
                ['category' => 'Limpieza', 'by_month' => ['2026-11' => 85000, '2026-12' => 15000], 'total' => 100000],
            ])
            ->where('summary.by_month', ['2026-11' => 5085000, '2026-12' => 15000])
            ->where('summary.total', 5100000));
});

test('it exports the period to Excel: the expenses and the summary', function () {
    reportExpense('2026-12-03', 'Limpieza', 15000, ['payee' => 'Colmado', 'reference' => 'F-1', 'payment_method' => 'efectivo']);
    reportExpense('2026-12-01', 'Nómina', 5000000);
    reportExpense('2026-12-10', 'Limpieza', 99999, ['voided_at' => now(), 'void_reason' => 'Duplicado']);
    reportExpense('2026-11-30', 'Nómina', 5000000); // outside the period

    $response = $this->actingAs($this->admin)
        ->get('/gastos/exportar?desde=2026-12-01&hasta=2026-12-21')
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=gastos_2026-12-01_a_2026-12-21.xlsx');

    $sheets = expenseSheets($response->streamedContent());
    $list = $sheets['Gastos'];
    expect($list[0])->toBe(['Fecha', 'Categoría', 'Descripción', 'Pagado a', 'Referencia', 'Forma de pago', 'Monto (RD$)', 'Registró', 'Estado'])
        ->and(count($list))->toBe(4)
        // Oldest first, as a report reads
        ->and($list[1][1])->toBe('Nómina')
        ->and($list[1][6])->toEqual(50000.0)
        ->and($list[2][3])->toBe('Colmado')
        ->and($list[2][4])->toBe('F-1')
        ->and($list[2][5])->toBe('Efectivo de caja')
        ->and($list[2][7])->toBe('Ana Admin')
        ->and($list[2][8])->toBe('')
        ->and($list[3][8])->toBe('Anulado: Duplicado');

    expect($sheets['Por categoría'])->toBe([
        ['Categoría', 'Dic. 2026', 'Total (RD$)'],
        ['Nómina', 50000, 50000],
        ['Limpieza', 150, 150],
        ['Total', 50150, 50150],
    ]);
});

test('the export follows the filters of the screen', function () {
    reportExpense('2026-12-03', 'Limpieza', 15000);
    reportExpense('2026-12-04', 'Nómina', 5000000);

    $response = $this->actingAs($this->cajero)
        ->get('/gastos/exportar?desde=2026-12-01&hasta=2026-12-21&categoria='.ExpenseCategory::where('name', 'Limpieza')->value('id'))
        ->assertOk();
    expect(count(expenseSheets($response->streamedContent())['Gastos']))->toBe(2);

    $this->actingAs($this->medico)->get('/gastos/exportar')->assertForbidden();
});
