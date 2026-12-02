<?php

namespace App\Actions;

use App\Actions\Studies\BillStudyOrders;
use App\Models\ImagingOrder;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A patient who comes only for analyses or imaging: create (or update) the
 * patient, order the studies without consulta and bill them right away, in
 * a single invoice with the results code, paid in Caja (ADR-030).
 */
class RegisterStudiesWalkIn
{
    public function __construct(
        private readonly CreatePatient $createPatient,
        private readonly UpdatePatient $updatePatient,
        private readonly OrderStudies $orderStudies,
        private readonly BillStudyOrders $billStudyOrders,
    ) {}

    /**
     * @param  array<string, mixed>  $patientData
     * @param  list<int>  $labTestIds
     * @param  list<int>  $imagingStudyIds
     * @return array{patient: Patient, numbers: list<string>, invoice: Invoice}
     */
    public function handle(?Patient $patient, array $patientData, array $labTestIds, array $imagingStudyIds, ?string $externalDoctor, User $user): array
    {
        return DB::transaction(function () use ($patient, $patientData, $labTestIds, $imagingStudyIds, $externalDoctor, $user): array {
            if ($patient === null) {
                $patient = $this->createPatient->handle($patientData);
            } elseif ($patientData !== []) {
                $this->updatePatient->handle($patient, $patientData);
                $patient->refresh();
            }

            $doctor = $externalDoctor !== null && trim($externalDoctor) !== '' ? trim($externalDoctor) : null;
            $numbers = $this->orderStudies->handle(
                $patient, 'externo', ['external_doctor' => $doctor], $labTestIds, $imagingStudyIds, null, $user,
            );

            $invoice = $this->billStudyOrders->handle(
                $patient,
                LabOrder::whereIn('number', $numbers)->get()->all(),
                ImagingOrder::whereIn('number', $numbers)->get()->all(),
                $user,
            );

            return ['patient' => $patient, 'numbers' => $numbers, 'invoice' => $invoice];
        });
    }
}
