<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Caja\CashShiftSummary;
use App\Actions\Gastos\ExpenseSummary;
use App\Actions\Gastos\RecordExpense;
use App\Actions\Gastos\UpdateExpense;
use App\Actions\Gastos\VoidExpense;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequest;
use App\Models\CashShift;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use App\Support\Toast;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Caja › Gastos */
class ExpenseController extends Controller
{
    public function index(Request $request, CashShiftSummary $summary, ExpenseSummary $report): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $this->filters($request);
        $expenses = $this->query($filters)->with(['category', 'supplier', 'creator'])
            ->orderByDesc('spent_on')->orderByDesc('id')->get();
        $counted = $expenses->whereNull('voided_at');
        $canManage = $user->can(RecordExpense::PERMISSION);
        $shift = CashShift::current();
        $ownShift = $shift !== null && ($shift->opened_by === $user->id || $user->hasRole('administrador'));

        return Inertia::render('gastos/index', [
            'expenses' => $expenses->map(fn (Expense $e): array => [
                'id' => $e->id,
                'spent_on' => $e->spent_on->toDateString(),
                'category' => $e->category->name,
                'description' => $e->description,
                'amount' => $e->amount,
                'payment_method' => $e->payment_method,
                'payee' => $e->payeeName(),
                'reference' => $e->reference,
                'note' => $e->note,
                'created_by' => $e->creator->name,
                'voided' => $e->voided_at !== null,
                'void_reason' => $e->void_reason,
                'category_id' => $e->expense_category_id,
                'supplier_id' => $e->supplier_id,
                'can_edit' => $e->voided_at === null && $e->canBeEditedBy($user),
                'can_void' => $e->voided_at === null && $canManage,
                'amount_editable' => $e->amountEditableBy($user),
            ])->values()->all(),
            'totals' => [
                'total' => (int) $counted->sum('amount'),
                'count' => $counted->count(),
                'by_method' => collect(array_keys(Expense::METHODS))
                    ->mapWithKeys(fn (string $m) => [$m => (int) $counted->where('payment_method', $m)->sum('amount')])->all(),
            ],
            'summary' => $report->handle($expenses, $filters['desde'], $filters['hasta']),
            'filters' => $filters,
            'categories' => ExpenseCategory::orderBy('position')->get(['id', 'name'])->all(),
            'category_items' => $canManage ? self::categoryItems() : [],
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name'])->all(),
            'methods' => Expense::METHODS,
            'can_manage' => $canManage,
            // The clinic's today: the browser's may be another day
            'today' => today()->toDateString(),
            'cash' => $ownShift && $shift->isOpen() && ! $shift->isPendingClose()
                ? ['available' => $summary->handle($shift)['expected_cash']]
                : null,
        ]);
    }

    public function store(ExpenseRequest $request, RecordExpense $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $expense = $action->handle($user, $request->validated());

        Toast::success('Gasto de '.Money::format($expense->amount).' registrado.');

        return back();
    }

    /** The period, with the filters of the screen: the expenses and the summary by category */
    public function export(Request $request, ExpenseSummary $report): StreamedResponse
    {
        $filters = $this->filters($request);
        $expenses = $this->query($filters)->with(['category', 'supplier', 'creator'])
            ->orderBy('spent_on')->orderBy('id')->get();
        $summary = $report->handle($expenses, $filters['desde'], $filters['hasta']);

        return response()->streamDownload(function () use ($expenses, $summary): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $bold = (new Style)->withFontBold(true);
            $date = (new Style)->withFormat('dd/mm/yyyy');
            $money = (new Style)->withFormat('#,##0.00');

            $writer->getCurrentSheet()->setName('Gastos');
            $writer->addRow(Row::fromValuesWithStyle(['Fecha', 'Categoría', 'Descripción', 'Pagado a', 'Referencia', 'Forma de pago', 'Monto (RD$)', 'Registró', 'Estado'], $bold));
            foreach ($expenses as $e) {
                $writer->addRow(new Row([
                    Cell::fromValue(new DateTimeImmutable($e->spent_on->toDateString()), $date),
                    Cell::fromValue($e->category->name),
                    Cell::fromValue($e->description),
                    Cell::fromValue($e->payeeName() ?? ''),
                    Cell::fromValue($e->reference ?? ''),
                    Cell::fromValue(Expense::METHODS[$e->payment_method] ?? $e->payment_method),
                    Cell::fromValue($e->amount / 100, $money),
                    Cell::fromValue($e->creator->name),
                    Cell::fromValue($e->voided_at !== null ? "Anulado: {$e->void_reason}" : ''),
                ]));
            }

            $writer->addNewSheetAndMakeItCurrent()->setName('Por categoría');
            $writer->addRow(Row::fromValuesWithStyle(['Categoría', ...array_map(ExpenseSummary::monthLabel(...), $summary['months']), 'Total (RD$)'], $bold));
            $line = fn (string $label, array $byMonth, int $total, ?Style $style = null): Row => new Row([
                Cell::fromValue($label, $style),
                ...array_map(fn (int $v): Cell => Cell::fromValue($v / 100, $money), array_values($byMonth)),
                Cell::fromValue($total / 100, $money),
            ]);
            foreach ($summary['rows'] as $row) {
                $writer->addRow($line($row['category'], $row['by_month'], $row['total']));
            }
            $writer->addRow($line('Total', $summary['by_month'], $summary['total'], $bold));

            $writer->close();
        }, "gastos_{$filters['desde']}_a_{$filters['hasta']}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function update(ExpenseRequest $request, Expense $expense, UpdateExpense $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($expense->canBeEditedBy($user), 403);
        $action->handle($expense, $user, $request->validated());

        Toast::success('Gasto actualizado.');

        return back();
    }

    public function void(Request $request, Expense $expense, VoidExpense $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->merge(['reason' => trim((string) $request->input('reason'))]);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Escribe por qué se anula.']);
        $action->handle($expense, $user, $data['reason']);

        Toast::success('Gasto anulado.');

        return back();
    }

    /**
     * Each category with how many expenses use it (for the categories dialog).
     *
     * @return list<array{id: int, name: string, count: int}>
     */
    public static function categoryItems(): array
    {
        return ExpenseCategory::withCount('expenses')->orderBy('position')->get()
            ->map(fn (ExpenseCategory $c): array => ['id' => $c->id, 'name' => $c->name, 'count' => (int) $c->getAttribute('expenses_count')])
            ->values()->all();
    }

    /**
     * The period (this month by default), category, method and text.
     *
     * @return array{desde: string, hasta: string, categoria: int|null, metodo: string|null, q: string}
     */
    private function filters(Request $request): array
    {
        $date = function (mixed $value, CarbonInterface $default): string {
            try {
                return is_string($value) && $value !== '' ? Carbon::parse($value)->toDateString() : $default->toDateString();
            } catch (\Throwable) {
                return $default->toDateString();
            }
        };
        $method = $request->query('metodo');

        return [
            'desde' => $date($request->query('desde'), today()->startOfMonth()),
            'hasta' => $date($request->query('hasta'), today()),
            'categoria' => is_numeric($request->query('categoria')) ? (int) $request->query('categoria') : null,
            'metodo' => is_string($method) && array_key_exists($method, Expense::METHODS) ? $method : null,
            'q' => trim((string) $request->query('q', '')),
        ];
    }

    /**
     * @param  array{desde: string, hasta: string, categoria: int|null, metodo: string|null, q: string}  $filters
     * @return Builder<Expense>
     */
    private function query(array $filters): Builder
    {
        return Expense::query()
            ->whereDate('spent_on', '>=', $filters['desde'])
            ->whereDate('spent_on', '<=', $filters['hasta'])
            ->when($filters['categoria'] !== null, fn (Builder $q) => $q->where('expense_category_id', $filters['categoria']))
            ->when($filters['metodo'] !== null, fn (Builder $q) => $q->where('payment_method', $filters['metodo']))
            ->when($filters['q'] !== '', function (Builder $q) use ($filters): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';
                $q->where(fn (Builder $w) => $w->where('description', 'like', $like)
                    ->orWhere('payee', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', $like)));
            });
    }
}
