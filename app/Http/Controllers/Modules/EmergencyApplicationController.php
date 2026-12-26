<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Emergencia\CorrectApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\CorrectApplicationRequest;
use App\Models\Emergency;
use App\Models\EmergencyApplication;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/** Corregir o anular a medication or supply applied in emergency */
class EmergencyApplicationController extends Controller
{
    public function update(CorrectApplicationRequest $request, Emergency $emergency, EmergencyApplication $application, CorrectApplication $action): RedirectResponse
    {
        $application = $action->update($application, $request->integer('quantity'), $request->validated('route'));

        Toast::success("{$application->description} corregido: ".implode(' · ', array_filter([
            (string) $application->quantity,
            $application->route,
        ])).'.');

        return back();
    }

    public function void(CorrectApplicationRequest $request, Emergency $emergency, EmergencyApplication $application, CorrectApplication $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $application = $action->void($application, $user, (string) $request->validated('reason'));

        Toast::success($application->inventory_item_id === null
            ? "{$application->description} anulado."
            : "{$application->description} anulado: volvió al almacén y se quitó el cargo.");

        return back();
    }
}
