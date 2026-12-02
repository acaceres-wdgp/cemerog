<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An instruction of the doctor for an emergency: given when the patient was
 * sent from Consulta, or added later in Emergencia.
 *
 * @property int $id
 * @property int $emergency_id
 * @property string $text
 * @property string $source consulta | emergencia
 * @property int $created_by
 */
class EmergencyInstruction extends Model
{
    protected $fillable = ['emergency_id', 'text', 'source', 'created_by'];

    /** @return BelongsTo<Emergency, $this> */
    public function emergency(): BelongsTo
    {
        return $this->belongsTo(Emergency::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
