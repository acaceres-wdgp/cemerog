<?php

use App\Models\Account;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Caja › Facturas: the list between two dates, with the filters of the
 * screen, exported to Excel (date, patient, amount and cash or credit).
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-02 15:00:00', 'UTC'));
    $this->rosa = User::factory()->create(['name' => 'Rosa Castillo']);
    $this->rosa->assignRole('caja');
    $this->juan = User::factory()->create(['name' => 'Juan Peña']);
    $this->juan->assignRole('secretaria');
});

/** An invoice issued on the given day (RD$ in centavos) */
function exportedInvoice(User $by, string $day, array $attributes = [], string $name = 'Ana Pérez', string $type = 'consulta'): Invoice
{
    [$first, $last] = explode(' ', $name, 2);
    $patient = Patient::factory()->create(['first_names' => $first, 'last_names' => $last]);
    $account = Account::create(['patient_id' => $patient->id, 'service_date' => $day, 'status' => 'facturada', 'opened_at' => now()]);
    $total = $attributes['total'] ?? 100000;
    $invoice = Invoice::create([
        'number' => 'tmp', 'account_id' => $account->id, 'patient_id' => $patient->id, 'status' => 'pendiente',
        'subtotal' => $total, 'total' => $total, 'paid_amount' => 0, 'issued_by' => $by->id,
        'issued_at' => Carbon::parse("{$day} 10:30", 'America/Santo_Domingo'),
        ...$attributes,
    ]);
    $invoice->update(['number' => Invoice::formatNumber($invoice->id)]);
    InvoiceLine::create(['invoice_id' => $invoice->id, 'type' => $type, 'description' => ucfirst($type), 'quantity' => 1, 'unit_price' => $total, 'total' => $total]);

    return $invoice;
}

/** @return list<list<mixed>> the rows of the first sheet */
function xlsxRows(string $content): array
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($path, $content);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $rows;
}

test('the screen filters between two dates', function () {
    exportedInvoice($this->rosa, '2026-11-10', name: 'Antes Del Rango');
    exportedInvoice($this->rosa, '2026-11-15', name: 'Dentro Del Rango');
    exportedInvoice($this->rosa, '2026-11-30', name: 'Último Día');
    exportedInvoice($this->rosa, '2026-12-01', name: 'Después Del Rango');

    $this->actingAs($this->rosa)
        ->get('/facturas?periodo=rango&desde=2026-11-15&hasta=2026-11-30')
        ->assertInertia(fn ($page) => $page
            ->where('filters.periodo', 'rango')
            ->where('filters.desde', '2026-11-15')
            ->where('filters.hasta', '2026-11-30')
            ->where('period_label', 'Del 15/11/2026 al 30/11/2026')
            ->has('invoices.data', 2)
            ->where('invoices.data.0.patient.full_name', 'Último Día')
            ->where('invoices.data.1.patient.full_name', 'Dentro Del Rango')
        );
});

test('it exports the filtered invoices to Excel with date, patient, amount and type', function () {
    exportedInvoice($this->rosa, '2026-11-15', ['total' => 150000], 'Ana Pérez');
    exportedInvoice($this->rosa, '2026-11-20', ['total' => 250050, 'credit_due_date' => '2026-12-20'], 'Luis Mejía');
    exportedInvoice($this->rosa, '2026-11-25', ['status' => 'anulada'], 'Anulada Prueba');
    exportedInvoice($this->rosa, '2026-10-01', name: 'Fuera Rango');

    $response = $this->actingAs($this->rosa)
        ->get('/facturas/exportar?periodo=rango&desde=2026-11-01&hasta=2026-11-30&estado=todas')
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=facturas_2026-11-01_a_2026-11-30.xlsx');

    $rows = xlsxRows($response->streamedContent());
    expect($rows[0])->toBe(['Factura', 'Fecha', 'Paciente', 'Tipo', 'Estado', 'Monto (RD$)'])
        ->and(count($rows))->toBe(4)
        // Oldest first, as a report reads
        ->and($rows[1][2])->toBe('Ana Pérez')
        ->and($rows[1][3])->toBe('Contado')
        ->and($rows[1][5])->toEqual(1500.0)
        ->and($rows[2][2])->toBe('Luis Mejía')
        ->and($rows[2][3])->toBe('Crédito')
        ->and($rows[2][5])->toEqual(2500.5)
        ->and($rows[3][4])->toBe('Anulada');
    expect($rows[1][1])->toBeInstanceOf(DateTimeInterface::class)
        ->and($rows[1][1]->format('Y-m-d'))->toBe('2026-11-15');
});

test('the export applies the same filters as the screen', function () {
    exportedInvoice($this->rosa, '2026-11-15', ['credit_due_date' => '2026-12-15'], 'Credito Rosa');
    exportedInvoice($this->rosa, '2026-11-16', [], 'Contado Rosa');
    exportedInvoice($this->juan, '2026-11-17', ['credit_due_date' => '2026-12-17'], 'Credito Juan');
    exportedInvoice($this->rosa, '2026-11-18', ['credit_due_date' => '2026-12-18', 'status' => 'pagada'], 'Credito Pagada', 'laboratorio');

    $rows = xlsxRows($this->actingAs($this->rosa)
        ->get("/facturas/exportar?periodo=rango&desde=2026-11-01&hasta=2026-11-30&condicion=credito&cajero={$this->rosa->id}&estado=pendiente")
        ->streamedContent());

    expect(array_column(array_slice($rows, 1), 2))->toBe(['Credito Rosa']);

    $rows = xlsxRows($this->actingAs($this->rosa)
        ->get('/facturas/exportar?periodo=rango&desde=2026-11-01&hasta=2026-11-30&area=Laboratorio')
        ->streamedContent());
    expect(array_column(array_slice($rows, 1), 2))->toBe(['Credito Pagada']);
});

test('only caja exports, and the range is checked', function () {
    $enfermera = User::factory()->create();
    $enfermera->assignRole('enfermeria');
    $this->actingAs($enfermera)->get('/facturas/exportar?periodo=rango&desde=2026-11-01&hasta=2026-11-30')->assertForbidden();

    // «Hasta» before «desde»: the dates are swapped, not an empty file
    exportedInvoice($this->rosa, '2026-11-15');
    $rows = xlsxRows($this->actingAs($this->rosa)
        ->get('/facturas/exportar?periodo=rango&desde=2026-11-30&hasta=2026-11-01')
        ->streamedContent());
    expect(count($rows))->toBe(2);
});
