<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Patients\SearchPatients;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use App\Support\ClinicTime;
use App\Support\InvoiceArea;
use App\Support\InvoicePresenter;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Caja › Facturas: every issued invoice, filtered by period, state, area,
 * condition, cashier and a search, with the KPIs of what is filtered.
 * Filters and pages run on the server; there can be thousands of invoices.
 */
class FacturasController extends Controller
{
    private const PER_PAGE = 15;

    private const PERIODS = ['hoy', 'semana', 'mes', 'todo', 'rango'];

    private const STATES = ['pendiente', 'pagada', 'anulada'];

    private const STATE_LABELS = ['pendiente' => 'Pendiente', 'pagada' => 'Pagada', 'anulada' => 'Anulada'];

    public function index(Request $request, InvoicePresenter $presenter, SearchPatients $searchPatients): Response
    {
        $filters = $this->filters($request);
        [$base, $listed] = $this->queries($filters, $searchPatients);

        $page = (clone $listed)
            ->with(['patient', 'issuer', 'lines:id,invoice_id,type'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $counts = (clone $base)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $selected = $request->integer('factura') ? Invoice::find($request->integer('factura')) : null;

        return Inertia::render('facturas/index', [
            'filters' => $filters,
            'period_label' => $this->periodLabel($filters),
            'invoices' => [
                'data' => collect($page->items())->map(fn (Invoice $i): array => $this->row($i))->all(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
            ],
            'kpis' => $this->kpis($base),
            'totals' => $this->kpis($listed),
            'counts' => [
                'todas' => (int) $counts->sum(),
                ...collect(self::STATES)->mapWithKeys(fn (string $s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
            ],
            'areas' => InvoiceArea::all(),
            'cashiers' => User::whereIn('id', Invoice::query()->distinct()->select('issued_by'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name])
                ->all(),
            'selected_invoice' => $selected ? [
                ...$presenter->detail($selected),
                'area' => InvoiceArea::of($selected->lines->pluck('type')),
                'condition' => $selected->credit_due_date ? 'Crédito' : 'Contado',
            ] : null,
        ]);
    }

    /**
     * «Exportar a Excel»: the invoices the screen lists with the same filters
     * (all states unless one is chosen), oldest first, as a report reads.
     */
    public function export(Request $request, SearchPatients $searchPatients): StreamedResponse
    {
        $filters = $this->filters($request);
        [, $listed] = $this->queries($filters, $searchPatients);
        [$from, $to] = $this->range($filters);
        $name = $from !== null && $to !== null
            ? "facturas_{$from->format('Y-m-d')}_a_{$to->format('Y-m-d')}.xlsx"
            : 'facturas_'.Carbon::now(ClinicTime::TIMEZONE)->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($listed): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $bold = (new Style)->withFontBold(true);
            $date = (new Style)->withFormat('dd/mm/yyyy');
            $money = (new Style)->withFormat('#,##0.00');
            $writer->addRow(Row::fromValuesWithStyle(['Factura', 'Fecha', 'Paciente', 'Tipo', 'Estado', 'Monto (RD$)'], $bold));

            (clone $listed)->with('patient')->orderBy('issued_at')->orderBy('id')
                ->chunk(500, function ($invoices) use ($writer, $date, $money): void {
                    foreach ($invoices as $invoice) {
                        /** @var Invoice $invoice */
                        $writer->addRow(new Row([
                            Cell::fromValue($invoice->number),
                            Cell::fromValue(new DateTimeImmutable($invoice->issued_at->copy()->setTimezone(ClinicTime::TIMEZONE)->format('Y-m-d')), $date),
                            Cell::fromValue($invoice->patient->full_name),
                            Cell::fromValue($invoice->credit_due_date ? 'Crédito' : 'Contado'),
                            Cell::fromValue(self::STATE_LABELS[$invoice->status] ?? $invoice->status),
                            Cell::fromValue($invoice->total / 100, $money),
                        ]));
                    }
                });

            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return array{periodo: string, desde: string, hasta: string, estado: string, area: string, condicion: string, cajero: int|string, q: string} */
    private function filters(Request $request): array
    {
        $period = in_array($request->query('periodo'), self::PERIODS, true) ? (string) $request->query('periodo') : 'mes';
        $date = fn (string $key): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) === 1
            && strtotime((string) $request->query($key)) !== false ? (string) $request->query($key) : null;
        $from = $date('desde');
        $to = $date('hasta');
        if ($period === 'rango') {
            // Without dates: this month; dates given backwards are swapped
            $now = Carbon::now(ClinicTime::TIMEZONE);
            $from ??= $now->copy()->startOfMonth()->toDateString();
            $to ??= $now->toDateString();
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
        }

        return [
            'periodo' => $period,
            'desde' => $period === 'rango' ? (string) $from : '',
            'hasta' => $period === 'rango' ? (string) $to : '',
            'estado' => in_array($request->query('estado'), self::STATES, true) ? (string) $request->query('estado') : 'todas',
            'area' => in_array($request->query('area'), InvoiceArea::all(), true) ? (string) $request->query('area') : '',
            'condicion' => in_array($request->query('condicion'), ['contado', 'credito'], true) ? (string) $request->query('condicion') : '',
            'cajero' => $request->integer('cajero') ?: '',
            'q' => trim((string) $request->query('q', '')),
        ];
    }

    /**
     * Everything but the state (the state tabs count over it), and what is listed.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: Builder<Invoice>, 1: Builder<Invoice>}
     */
    private function queries(array $filters, SearchPatients $searchPatients): array
    {
        $base = Invoice::query();
        [$from, $to] = $this->range($filters);
        if ($from !== null) {
            // Dates are stored in the app time zone: compare in it, not in UTC
            $base->where('issued_at', '>=', $from->setTimezone((string) config('app.timezone')));
        }
        if ($to !== null) {
            $base->where('issued_at', '<=', $to->copy()->endOfDay()->setTimezone((string) config('app.timezone')));
        }
        if ($filters['area'] !== '') {
            InvoiceArea::scope($base, $filters['area']);
        }
        if ($filters['condicion'] !== '') {
            $filters['condicion'] === 'credito'
                ? $base->whereNotNull('credit_due_date')
                : $base->whereNull('credit_due_date');
        }
        if ($filters['cajero'] !== '') {
            $base->where('issued_by', $filters['cajero']);
        }
        if ($filters['q'] !== '') {
            $this->applySearch($base, $filters['q'], $searchPatients);
        }

        $listed = (clone $base)->when(
            $filters['estado'] !== 'todas',
            fn (Builder $q) => $q->where('status', $filters['estado']),
        );

        return [$base, $listed];
    }

    /**
     * Start and end day of the period in the clinic's time zone (null: open)
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: Carbon|null, 1: Carbon|null}
     */
    private function range(array $filters): array
    {
        $now = Carbon::now(ClinicTime::TIMEZONE);

        return match ($filters['periodo']) {
            'hoy' => [$now->copy()->startOfDay(), null],
            'semana' => [$now->copy()->startOfDay()->subDays(6), null],
            'mes' => [$now->copy()->startOfMonth(), null],
            'rango' => [
                Carbon::parse((string) $filters['desde'], ClinicTime::TIMEZONE)->startOfDay(),
                Carbon::parse((string) $filters['hasta'], ClinicTime::TIMEZONE)->startOfDay(),
            ],
            default => [null, null],
        };
    }

    /** @param  array<string, mixed>  $filters */
    private function periodLabel(array $filters): string
    {
        $now = Carbon::now(ClinicTime::TIMEZONE)->locale('es');
        if ($filters['periodo'] === 'rango') {
            [$from, $to] = $this->range($filters);

            return 'Del '.$from?->format('d/m/Y').' al '.$to?->format('d/m/Y');
        }

        return match ($filters['periodo']) {
            'hoy' => 'Hoy · '.$now->format('d/m/Y'),
            'semana' => 'Del '.$now->copy()->subDays(6)->format('d/m').' al '.$now->format('d/m/Y'),
            'mes' => mb_convert_case($now->isoFormat('MMMM YYYY'), MB_CASE_TITLE),
            default => 'Todas las fechas',
        };
    }

    /**
     * Patient name or cédula (via SearchPatients, never LIKE on encrypted
     * columns) or the invoice number, with or without «F-» and zeros.
     *
     * @param  Builder<Invoice>  $query
     */
    private function applySearch(Builder $query, string $q, SearchPatients $searchPatients): void
    {
        $number = preg_match('/^F-?0*(\d+)$/i', $q, $m) ? (int) $m[1]
            : (preg_match('/^\d{1,7}$/', $q) ? (int) $q : null);

        $query->where(function (Builder $w) use ($q, $number, $searchPatients) {
            if (mb_strlen($q) >= 3) {
                $w->whereHas('patient', fn (Builder $p) => $searchPatients->applyTo($p, $q));
            }
            if ($number !== null) {
                $w->orWhere('id', $number);
            }
            if (mb_strlen($q) < 3 && $number === null) {
                $w->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Billed, collected and pending money of the invoices; voided ones are
     * counted apart and are not money.
     *
     * @param  Builder<Invoice>  $query
     * @return array<string, int>
     */
    private function kpis(Builder $query): array
    {
        $row = (clone $query)->toBase()->selectRaw("
            coalesce(sum(case when status <> 'anulada' then total else 0 end), 0) as billed,
            coalesce(sum(case when status <> 'anulada' then 1 else 0 end), 0) as billed_count,
            coalesce(sum(case when status <> 'anulada' then paid_amount else 0 end), 0) as collected,
            coalesce(sum(case when status = 'pendiente' and total > paid_amount then total - paid_amount else 0 end), 0) as pending,
            coalesce(sum(case when status = 'pendiente' and total > paid_amount then 1 else 0 end), 0) as pending_count,
            coalesce(sum(case when status = 'anulada' then total else 0 end), 0) as voided,
            coalesce(sum(case when status = 'anulada' then 1 else 0 end), 0) as voided_count
        ")->first();

        return array_map('intval', (array) $row);
    }

    /** @return array<string, mixed> */
    private function row(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'status' => $invoice->status,
            'issued_on' => $invoice->issued_at->copy()->setTimezone(ClinicTime::TIMEZONE)->format('d/m/Y'),
            'issued_time' => ClinicTime::time($invoice->issued_at),
            'patient' => [
                'id' => $invoice->patient->id,
                'full_name' => $invoice->patient->full_name,
                'document_number' => $invoice->patient->document_number,
            ],
            'area' => InvoiceArea::of($invoice->lines->map(fn (InvoiceLine $l) => $l->type)),
            'condition' => $invoice->credit_due_date ? 'Crédito' : 'Contado',
            'total' => $invoice->total,
            'paid_amount' => $invoice->paid_amount,
            'balance' => $invoice->balance(),
            'cashier' => $invoice->issuer->name,
        ];
    }
}
