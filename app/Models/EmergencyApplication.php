<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A medication or supply applied to a patient in emergency.
 *
 * @property int $id
 * @property int|null $emergency_id
 * @property int|null $admission_id Internamiento reuses these applications
 * @property string $kind medicamento | insumo
 * @property int|null $inventory_item_id
 * @property string $description
 * @property int $quantity
 * @property string|null $route
 * @property int $unit_price
 * @property int $total
 * @property bool $brought_by_patient
 * @property int|null $stock_left
 * @property Carbon $applied_at
 * @property int $applied_by
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property-read User $applier
 * @property-read User|null $voider
 * @property-read Emergency|null $emergency
 * @property-read Admission|null $admission
 */
class EmergencyApplication extends Model
{
    protected $fillable = [
        'emergency_id', 'admission_id', 'kind', 'inventory_item_id', 'description', 'quantity', 'route',
        'unit_price', 'total', 'brought_by_patient', 'stock_left', 'applied_at', 'applied_by',
        'voided_at', 'voided_by', 'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'total' => 'integer',
            'brought_by_patient' => 'boolean',
            'stock_left' => 'integer',
            'applied_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    /** @return BelongsTo<User, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** @return BelongsTo<Emergency, $this> */
    public function emergency(): BelongsTo
    {
        return $this->belongsTo(Emergency::class);
    }

    /** @return BelongsTo<Admission, $this> */
    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** The account of the emergency or stay it was applied in */
    public function account(): Account
    {
        /** @var Emergency|Admission $owner */
        $owner = $this->emergency ?? $this->admission;

        return $owner->account;
    }
}
