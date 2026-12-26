<?php

namespace App\Actions\Emergencia;

use App\Models\Emergency;
use App\Models\EmergencyApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Medications or supplies applied in emergency, all or nothing (see RecordApplication) */
class ApplyToEmergency
{
    public function __construct(private readonly RecordApplication $record) {}

    /**
     * @param  list<array{item: int|null, description: string|null, quantity: int, route: string|null}>  $entries
     * @return list<EmergencyApplication>
     */
    public function handle(Emergency $emergency, User $user, string $kind, array $entries): array
    {
        return DB::transaction(function () use ($emergency, $user, $kind, $entries): array {
            EnsureEmergencyActive::check($emergency);

            return $this->record->many(['emergency_id' => $emergency->id], $emergency->account_id, $user, $kind, $entries);
        });
    }
}
