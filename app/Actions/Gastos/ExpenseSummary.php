<?php

namespace App\Actions\Gastos;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * How much went to each category, month by month, in a period: only the
 * categories with expenses, in their order; voided expenses do not count.
 */
class ExpenseSummary
{
    private const MONTHS = ['Ene.', 'Feb.', 'Mar.', 'Abr.', 'May.', 'Jun.', 'Jul.', 'Ago.', 'Sep.', 'Oct.', 'Nov.', 'Dic.'];

    /**
     * @param  Collection<int, Expense>  $expenses
     * @return array{months: list<string>, rows: list<array{category: string, by_month: array<string, int>, total: int}>, by_month: array<string, int>, total: int}
     */
    public function handle(Collection $expenses, string $from, string $to): array
    {
        $months = [];
        foreach (CarbonPeriod::create(substr($from, 0, 7).'-01', '1 month', $to) as $month) {
            $months[] = $month->format('Y-m');
        }
        $zero = array_fill_keys($months, 0);
        $counted = $expenses->whereNull('voided_at');
        $byMonth = fn (Collection $items): array => array_replace($zero, $items
            ->groupBy(fn (Expense $e): string => $e->spent_on->format('Y-m'))
            ->map(fn (Collection $g): int => (int) $g->sum('amount'))
            ->only($months)->all());

        $rows = ExpenseCategory::orderBy('position')->get()
            ->map(function (ExpenseCategory $c) use ($counted, $byMonth): array {
                $items = $counted->where('expense_category_id', $c->id);

                return ['category' => $c->name, 'by_month' => $byMonth($items), 'total' => (int) $items->sum('amount')];
            })
            ->filter(fn (array $row): bool => $row['total'] > 0)
            ->values()->all();

        return ['months' => $months, 'rows' => $rows, 'by_month' => $byMonth($counted), 'total' => (int) $counted->sum('amount')];
    }

    /** «Dic. 2026» */
    public static function monthLabel(string $month): string
    {
        return self::MONTHS[(int) substr($month, 5, 2) - 1].' '.substr($month, 0, 4);
    }
}
