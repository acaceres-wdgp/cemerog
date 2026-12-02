<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Emergencia\EnsureEmergencyActive;
use App\Actions\OrderStudies;
use App\Http\Controllers\Controller;
use App\Http\Requests\StudyOrderRequest;
use App\Models\Admission;
use App\Models\Emergency;
use App\Models\ImagingOrder;
use App\Models\ImagingStudy;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\Turn;
use App\Models\User;
use App\Support\Clinic;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** «Ordenar estudios» (laboratory and imaging) from Consulta and Emergencia */
class StudyOrderController extends Controller
{
    public function storeFromTurn(StudyOrderRequest $request, Turn $turn, OrderStudies $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $numbers = $action->handle($turn->patient, 'consulta', [
            'turn_id' => $turn->id,
            'doctor_id' => $turn->doctor_id,
        ], $request->testIds(), $request->studyIds(), $request->validated('indication'), $user);

        Toast::success(OrderStudies::message($numbers));

        return back();
    }

    /**
     * «Imprimir indicación»: the studies ordered in this consultation, without
     * prices, so the patient can do them here or elsewhere. Only the doctor
     * of the consultation, also after the discharge.
     */
    public function printFromTurn(Request $request, Turn $turn): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->doctor !== null && $turn->doctor_id === $user->doctor->id, 403);

        $labOrders = LabOrder::with('items.test')->where('turn_id', $turn->id)->where('status', '!=', 'cancelada')->orderBy('id')->get();
        $imagingOrders = ImagingOrder::where('turn_id', $turn->id)->where('status', '!=', 'cancelada')->orderBy('id')->get();
        $studies = ImagingStudy::whereIn('id', $imagingOrders->pluck('imaging_study_id'))->get()->keyBy('id');
        $turn->load(['patient', 'doctor.specialty']);

        return Inertia::render('consulta/indicacion-imprimir', [
            'indication' => [
                'date' => $turn->arrived_at->format('d/m/Y'),
                'turn_number' => $turn->turn_number,
                'patient' => [
                    'full_name' => $turn->patient->full_name,
                    'age' => $turn->patient->age,
                    'sex' => $turn->patient->sex,
                    'document_number' => $turn->patient->document_type === 'no_tiene' ? null : $turn->patient->document_number,
                ],
                'doctor' => [
                    'name' => $turn->doctor->name,
                    'exequatur' => $turn->doctor->exequatur,
                    'specialty' => $turn->doctor->specialty->name,
                ],
                'lab' => $labOrders->flatMap(fn (LabOrder $o) => $o->items->map(fn (LabOrderItem $i): string => $i->name))->values()->all(),
                'imaging' => $imagingOrders->map(fn (ImagingOrder $o): string => $o->name)->values()->all(),
                'clinical_indication' => $labOrders->pluck('indication')->merge($imagingOrders->pluck('indication'))
                    ->filter()->unique()->implode(' · '),
                'preparations' => $labOrders->flatMap(fn (LabOrder $o) => $o->items->map(fn (LabOrderItem $i): ?string => $i->test->preparation))
                    ->merge($imagingOrders->map(fn (ImagingOrder $o): ?string => $studies[$o->imaging_study_id]->preparation ?? null))
                    ->filter()->unique()->values()->all(),
            ],
            'clinic' => Clinic::info(),
        ]);
    }

    public function storeFromAdmission(StudyOrderRequest $request, Admission $admission, OrderStudies $action): RedirectResponse
    {
        if (! $admission->isActive()) {
            return back()->withErrors(['admission' => 'El paciente ya fue dado de alta.']);
        }
        /** @var User $user */
        $user = $request->user();

        // Charged when done, to the account of the stay (GetOrOpenDailyAccount)
        $numbers = $action->handle($admission->patient, 'internamiento', [
            'doctor_id' => $admission->doctor_id,
        ], $request->testIds(), $request->studyIds(), $request->validated('indication'), $user);

        Toast::success(OrderStudies::message($numbers));

        return back();
    }

    public function storeFromEmergency(StudyOrderRequest $request, Emergency $emergency, OrderStudies $action): RedirectResponse
    {
        EnsureEmergencyActive::check($emergency);
        /** @var User $user */
        $user = $request->user();

        $numbers = $action->handle($emergency->patient, 'emergencia', [
            'emergency_id' => $emergency->id,
            'doctor_id' => $emergency->doctor_id,
        ], $request->testIds(), $request->studyIds(), $request->validated('indication'), $user);

        Toast::success(OrderStudies::message($numbers));

        return back();
    }
}
