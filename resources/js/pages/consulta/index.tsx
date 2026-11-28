import React, { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { UserX } from 'lucide-react';
import { Props, TurnItem } from './types';
import QueueSelector from './components/QueueSelector';
import PatientHeader from './components/PatientHeader';
import NotaClinica from './components/NotaClinica';
import HistorialPanel from './components/HistorialPanel';
import RecetaTab from './components/RecetaTab';
import CuentaOrdenesTab from './components/CuentaOrdenesTab';
import ConsultaActions from './components/ConsultaActions';
import EmptyState from '@/components/cemerog/EmptyState';
import type { PrescriptionData } from './types';

/** Everything the page shows of the active patient; loaded together */
const PATIENT_PROPS = [
    'historial',
    'historial_patient',
    'charges',
    'charges_total',
    'lab_orders',
    'imaging_orders',
];

// ─── Main Page ────────────────────────────────────────────────────────────────

export default function ConsultaIndex({
    can_attend,
    turns_en_consulta,
    turns_en_espera,
    historial,
    historial_patient,
    prescriptions,
    charges,
    charges_total,
    lab_orders,
    imaging_orders,
}: Props) {
    // The patient of the URL when it is in the queue, else the one in consultation
    const [activeTurn, setActiveTurn] = useState<TurnItem | null>(
        () =>
            [...turns_en_consulta, ...turns_en_espera].find(
                (t) => t.patient.id === historial_patient?.id,
            ) ??
            turns_en_consulta[0] ??
            null,
    );
    const [showQueue, setShowQueue] = useState(false);
    const [activeTab, setActiveTab] = useState<'nota' | 'receta' | 'cuenta'>(
        'nota',
    );

    // Auto-advance or clear activeTurn when the lists change (e.g. after discharge),
    // and take the patient called with «Llamar siguiente» when none is active.
    // This is the only place that advances: an onSuccess callback would still
    // hold the pre-discharge lists and pick the discharged turn again.
    useEffect(() => {
        const allIds = new Set([
            ...turns_en_consulta.map((t) => t.id),
            ...turns_en_espera.map((t) => t.id),
        ]);
        if (activeTurn === null || !allIds.has(activeTurn.id)) {
            const next = turns_en_consulta[0] ?? null;
            if (next?.id !== activeTurn?.id) setActiveTurn(next);
        }
    }, [turns_en_consulta, turns_en_espera]);

    // The data on screen must be the active patient's: whatever way the patient
    // changed, load all of it. Each patient is requested once, so a patient the
    // server cannot find is not requested again and again.
    const activePatientId = activeTurn?.patient.id ?? null;
    const patientLoaded =
        activePatientId !== null && historial_patient?.id === activePatientId;
    const requestedPatient = useRef<number | null>(null);
    useEffect(() => {
        if (activePatientId === null || patientLoaded) return;
        if (requestedPatient.current === activePatientId) return;
        requestedPatient.current = activePatientId;
        router.get(
            '/consulta',
            { patient_id: String(activePatientId) },
            { preserveState: true, preserveScroll: true, only: PATIENT_PROPS },
        );
    }, [activePatientId, patientLoaded]);

    const antecedents = historial_patient?.antecedents ?? null;
    const displayedHistorial = historial ?? [];

    if (!can_attend) {
        return (
            <div className="flex flex-col gap-5">
                <h1 className="m-0 font-serif text-[22px] font-bold text-text-heading">
                    Consulta
                </h1>
                <div className="rounded-2xl border border-card-border bg-white px-6 py-12">
                    <EmptyState
                        icon={UserX}
                        title="Usuario no vinculado a un médico activo"
                        description="Tu usuario no está vinculado a un médico activo. Contacta al administrador."
                    />
                </div>
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-5">
            {/* Queue panel toggle + selector */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="m-0 font-serif text-[22px] font-bold text-text-heading">
                        Consulta
                    </h1>
                    <p className="m-0 text-[13px] text-muted">
                        {turns_en_consulta.length} en consulta ·{' '}
                        {turns_en_espera.length} en espera
                    </p>
                </div>
                <button
                    onClick={() => setShowQueue((v) => !v)}
                    className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border border-secondary-border bg-secondary-bg px-[14px] font-sans text-sm font-medium"
                >
                    {showQueue ? '✕ Cerrar cola' : '☰ Ver cola de turnos'}
                </button>
            </div>

            {showQueue && (
                <div className="overflow-hidden rounded-[14px] border border-card-border bg-white">
                    <div className="border-b border-divider px-5 py-3 text-sm font-semibold">
                        Cola de pacientes – hoy
                    </div>
                    <QueueSelector
                        turnsEspera={turns_en_espera}
                        turnsConsulta={turns_en_consulta}
                        activeTurnId={activeTurn?.id ?? null}
                        onSelect={(t) => {
                            requestedPatient.current = null;
                            setActiveTurn(t);
                            setShowQueue(false);
                        }}
                    />
                </div>
            )}

            {activeTurn ? (
                <>
                    {/* Patient header */}
                    <PatientHeader turn={activeTurn} />

                    {/* Action bar */}
                    <ConsultaActions
                        activeTab={activeTab}
                        setActiveTab={setActiveTab}
                        turn={activeTurn}
                        turnsEnEspera={turns_en_espera}
                        onSelectTurn={(t) => {
                            requestedPatient.current = null;
                            setActiveTurn(t);
                        }}
                    />

                    {/* NOTA */}
                    {activeTab === 'nota' && (
                        <NotaClinica
                            key={activeTurn.patient.id}
                            turn={activeTurn}
                            antecedents={patientLoaded ? antecedents : null}
                            antecedentsLoading={!patientLoaded}
                            patientId={activeTurn.patient.id}
                        />
                    )}

                    {/* RECETA */}
                    {activeTab === 'receta' && (
                        <RecetaTab
                            key={activeTurn.id}
                            turn={activeTurn}
                            prescription={
                                (prescriptions?.[activeTurn.id] as
                                    | PrescriptionData
                                    | undefined) ?? null
                            }
                            isDischargedTurn={false}
                        />
                    )}

                    {/* CUENTA */}
                    {activeTab === 'cuenta' && !patientLoaded && (
                        <LoadingCard>Cargando órdenes y cargos…</LoadingCard>
                    )}
                    {activeTab === 'cuenta' && patientLoaded && (
                        <CuentaOrdenesTab
                            charges={charges ?? []}
                            chargesTotal={charges_total ?? 0}
                            labOrders={lab_orders ?? []}
                            imagingOrders={imaging_orders ?? []}
                        />
                    )}
                </>
            ) : (
                /* No active turn */
                <div className="rounded-2xl border border-card-border bg-white px-6 py-12 text-center">
                    <div className="mb-3 text-[40px]">🩺</div>
                    <div className="mb-2 font-serif text-[18px] font-semibold text-text-heading">
                        Sin paciente activo
                    </div>
                    <p className="m-0 mb-5 text-muted">
                        Selecciona un paciente de la cola de turnos para iniciar
                        la consulta.
                    </p>
                    <button
                        onClick={() => setShowQueue(true)}
                        className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border-0 bg-primary px-4 font-sans text-sm font-medium text-white"
                    >
                        ☰ Ver cola de turnos
                    </button>
                </div>
            )}

            {/* Historial clínico */}
            {activeTurn && !patientLoaded ? (
                <LoadingCard>Cargando historial…</LoadingCard>
            ) : (
                <HistorialPanel
                    historial={activeTurn ? displayedHistorial : []}
                />
            )}
        </div>
    );
}

function LoadingCard({ children }: { children: React.ReactNode }) {
    return (
        <div className="rounded-2xl border border-card-border bg-white px-6 py-10 text-center text-[13px] text-muted">
            {children}
        </div>
    );
}
