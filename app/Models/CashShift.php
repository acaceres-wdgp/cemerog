<?php

namespace App\Models;

use App\Support\ClinicTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A cash register shift. The clinic has a single register, so at most one
 * shift is open at a time (enforced by the unique `open_lock` column).
 *
 * @property int $id
 * @property int $opened_by
 * @property Carbon $opened_at
 * @property int $opening_amount
 * @property array<string, int>|null $opening_denominations
 * @property string $status abierto | cerrado
 * @property bool|null $open_lock
 * @property int|null $closed_by
 * @property Carbon|null $closed_at
 * @property int|null $expected_cash
 * @property int|null $counted_cash
 * @property array<string, int>|null $counted_denominations
 * @property int|null $counted_card
 * @property int|null $counted_transfer
 * @property int|null $difference
 * @property string|null $close_note
 * @property-read User $opener
 * @property-read User|null $closer
 * @property-read Collection<int, CashWithdrawal> $withdrawals
 * @property-read Collection<int, Receipt> $receipts
 */
class CashShift extends Model
{
    protected $fillable = [
        'opened_by',
        'opened_at',
        'opening_amount',
        'opening_denominations',
        'status',
        'open_lock',
        'closed_by',
        'closed_at',
        'expected_cash',
        'counted_cash',
        'counted_denominations',
        'counted_card',
        'counted_transfer',
        'difference',
        'close_note',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_amount' => 'integer',
            'opening_denominations' => 'array',
            'open_lock' => 'boolean',
            'expected_cash' => 'integer',
            'counted_cash' => 'integer',
            'counted_denominations' => 'array',
            'counted_card' => 'integer',
            'counted_transfer' => 'integer',
            'difference' => 'integer',
        ];
    }

    /** The shift currently open, if any. */
    public static function current(): ?self
    {
        return self::query()->open()->first();
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'abierto');
    }

    public function isOpen(): bool
    {
        return $this->status === 'abierto';
    }

    /**
     * A shift is used on the day it was opened, and a night shift keeps
     * collecting past midnight: it is left open from a previous day only at
     * 6:00 of the next day. From then it is counted and closed, and nothing
     * more is collected in it. A shift opened today, even before 6:00 (after
     * closing a forgotten one), works all day.
     */
    public const DAY_STARTS_AT = 6;

    /** 6:00 of the day after it was opened, in the clinic's time */
    public function pendingCloseFrom(): CarbonInterface
    {
        return $this->opened_at->copy()->setTimezone(ClinicTime::TIMEZONE)
            ->startOfDay()->addDay()->setTime(self::DAY_STARTS_AT, 0);
    }

    public function isPendingClose(): bool
    {
        return $this->isOpen() && now()->gte($this->pendingCloseFrom());
    }

    /** Its opener or an administrator, while it is not left open from a previous day */
    public function canCollect(User $user): bool
    {
        return $this->canBeOperatedBy($user) && ! $this->isPendingClose();
    }

    /** Count, close or correct it: its opener or an administrator */
    public function canBeOperatedBy(User $user): bool
    {
        return $this->isOpen() && ($this->opened_by === $user->id || $user->hasRole('administrador'));
    }

    /**
     * «el 09/11/2026 a las 8:00 AM», when it was opened, in the clinic's time
     */
    public function openedWhen(): string
    {
        $at = $this->opened_at->copy()->setTimezone(ClinicTime::TIMEZONE);

        return 'el '.$at->format('d/m/Y').' a las '.ClinicTime::time($at);
    }

    /** «El turno de caja abierto el 09/11/2026 a las 8:00 AM no se cerró.» */
    public function pendingCloseMessage(string $then): string
    {
        return "El turno de caja abierto {$this->openedWhen()} no se cerró. Cuádralo y ciérralo{$then}.";
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<CashWithdrawal, $this> */
    public function withdrawals(): HasMany
    {
        return $this->hasMany(CashWithdrawal::class);
    }

    /** @return HasMany<Receipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }
}
