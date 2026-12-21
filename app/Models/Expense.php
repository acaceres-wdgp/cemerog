<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something the clinic paid. Cash from the register is a withdrawal of the
 * open shift (cash_withdrawal_id). A voided expense is kept but not counted.
 *
 * @property int $id
 * @property Carbon $spent_on
 * @property int $expense_category_id
 * @property string $description
 * @property int $amount centavos
 * @property string $payment_method efectivo | transferencia | cheque | tarjeta
 * @property int|null $supplier_id
 * @property string|null $payee
 * @property string|null $reference
 * @property string|null $note
 * @property int|null $cash_withdrawal_id
 * @property int $created_by
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon $created_at
 * @property-read ExpenseCategory $category
 * @property-read Supplier|null $supplier
 * @property-read User $creator
 */
class Expense extends Model
{
    public const METHODS = [
        'efectivo' => 'Efectivo de caja',
        'transferencia' => 'Transferencia',
        'cheque' => 'Cheque',
        'tarjeta' => 'Tarjeta',
    ];

    protected $fillable = [
        'spent_on', 'expense_category_id', 'description', 'amount', 'payment_method', 'supplier_id', 'payee',
        'reference', 'note', 'cash_withdrawal_id', 'created_by', 'voided_at', 'voided_by', 'void_reason',
    ];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'amount' => 'integer', 'voided_at' => 'datetime'];
    }

    /** @param Builder<self> $query */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /** Who was paid: the supplier or the name written */
    public function payeeName(): ?string
    {
        return $this->supplier !== null ? $this->supplier->name : $this->payee;
    }

    /** Fixed the same day by whoever recorded it; later, by the administrator */
    public function canBeEditedBy(User $user): bool
    {
        return $user->can('gastos.administrar') || ($this->created_by === $user->id && $this->created_at->isToday());
    }

    /** Cash already left the register: its amount is fixed (void it and record it again) */
    public function amountEditableBy(User $user): bool
    {
        return $this->payment_method !== 'efectivo' && $user->can('gastos.administrar');
    }

    /** @return BelongsTo<CashWithdrawal, $this> */
    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(CashWithdrawal::class, 'cash_withdrawal_id');
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
