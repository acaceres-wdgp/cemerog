import React, { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { UserX } from 'lucide-react';
import { Props, TurnItem } from './types';
import QueueSelector from './components/QueueSelector';
import PatientHeader from './components/PatientHeader';
import NotaClinica from './components/NotaClinica';
import HistorialPanel from './components/HistorialPanel';
import RecetaTab from './components/RecetaTab';
import CuentaOrdenesTab from './components/CuentaOrdenesTab';
import ConsultaActions from './components/ConsultaActions';
import AttendPatientDialog from './components/AttendPatientDialog';
import UnclosedConsultations from './components/UnclosedConsultations';
import EmptyState from '@/components/cemerog/EmptyState';
import consulta from '@/routes/consulta';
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

/** «Tienes cambios sin guardar en la nota clínica y la receta. ¿Descartarlos?» */
function discardQuestion(note: boolean, prescription: boolean): string {
    const what = [note && 'la nota clínica', prescription && 'la receta']
        .filter(Boolean)
        .join(' y ');
    return `Tienes cambios sin guardar en ${what}. ¿Descartarlos?`;
}

const turnLabel = (t: TurnItem) =>
    `T-${String(t.turn_number).padStart(2, '0')}`;

/**
 * «Llamar siguiente»: the server takes the turn the doctor picked or, without
 * one, the first waiting turn of the doctor
 */
function callPatient(turnId?: number) {
    router.post(
        '/turnos/llamar-siguiente',
        turnId === undefined ? {} : { turn_id: turnId },
        {
            preserveScroll: true,
            onError: (errors: Record<string, string>) => {
                if (errors.queue) {
                    toast.error(errors.queue);
                }
            },
        },
    );
}

// ─── Main Page ────────────────────────────────────────────────────────────────

export default function ConsultaIndex({
    can_attend,
    turns_en_consulta,
    turns_en_espera,
    historial,
    historial_patient,
    prescriptions,
    notes,
    charges,
    charges_total,
    lab_orders,
    imaging_orders,
    unclosed_turns = [],
}: Props) {
    // The doctor attends one patient at a time: only a patient in consultation
    // is opened, the one of the URL when there are several
    const [activeTurn, setActiveTurn] = useState<TurnItem | null>(
        () =>
            turns_en_consulta.find(
                (t) => t.patient.id === historial_patient?.id,
            ) ??
            turns_en_consulta[0] ??
            null,
    );
    const [showQueue, setShowQueue] = useState(false);
    // «Atender paciente»: a new or existing patient, without the queue
    const [attending, setAttending] = useState(false);
    const canAttendNew = turns_en_consulta.length === 0;
    const [activeTab, setActiveTab] = useState<'nota' | 'receta' | 'cuenta'>(
        'nota',
    );

    // Clear activeTurn when its attention ends (discharge, emergency, admission)
    // and take the patient called with «Llamar siguiente» when none is active.
    // This is the only place that advances: an onSuccess callback would still
    // hold the pre-discharge lists and pick the discharged turn again.
    useEffect(() => {
        if (
            activeTurn === null ||
            !turns_en_consulta.some((t) => t.id === activeTurn.id)
        ) {
            const next = turns_en_consulta[0] ?? null;
            if (next?.id !== activeTurn?.id) setActiveTurn(next);
        }
    }, [turns_en_consulta]);

    const nextWaiting = turns_en_espera[0] ?? null;

    // Unsaved changes of the note and the prescription are not discarded
    // without asking: not when the attention ends, the patient changes or the
    // doctor leaves Consulta
    const noteDirty = useRef(false);
    const prescriptionDirty = useRef(false);
    const hasUnsaved = () => noteDirty.current || prescriptionDirty.current;
    const confirmDiscard = () =>
        !hasUnsaved() ||
        window.confirm(
            discardQuestion(noteDirty.current, prescriptionDirty.current),
        );
    useEffect(() => {
        const removeListener = router.on('before', (event) => {
            const { url, method } = event.detail.visit;
            if (method !== 'get' || url.pathname === '/consulta') return;
            if (!confirmDiscard()) event.preventDefault();
        });
        const onUnload = (e: BeforeUnloadEvent) => {
            if (hasUnsaved()) e.preventDefault();
        };
        window.addEventListener('beforeunload', onUnload);
        return () => {
            removeListener();
            window.removeEventListener('beforeunload', onUnload);
        };
    }, []);

    // The data on screen must be the active patient's: whatever way the patient
    // changed, load all of it. Each patient is requested once, so a patient the
    // server cannot find is not requested again and again.
    // A turn whose attention just ended is about to be cleared: nothing to load
    const activeInConsultation = turns_en_consulta.some(
        (t) => t.id === activeTurn?.id,
    );
    const activePatientId = activeInConsultation
        ? (activeTurn?.patient.id ?? null)
        : null;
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
                <div className="flex flex-wrap gap-2">
                    {canAttendNew && (
                        <button
                            type="button"
                            onClick={() => setAttending(true)}
                            className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border border-secondary-border bg-secondary-bg px-[14px] font-sans text-sm font-medium"
                        >
                            ＋ Atender paciente
                        </button>
                    )}
                    <button
                        onClick={() => setShowQueue((v) => !v)}
                        className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border border-secondary-border bg-secondary-bg px-[14px] font-sans text-sm font-medium"
                    >
                        {showQueue ? '✕ Cerrar cola' : '☰ Ver cola de turnos'}
                    </button>
                </div>
            </div>

            <UnclosedConsultations turns={unclosed_turns} />

            {attending && (
                <AttendPatientDialog open onClose={() => setAttending(false)} />
            )}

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
                            if (t.id !== activeTurn?.id && !confirmDiscard())
                                return;
                            requestedPatient.current = null;
                            setActiveTurn(t);
                            setShowQueue(false);
                        }}
                        onCall={(t) => {
                            callPatient(t.id);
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
                        confirmDiscard={confirmDiscard}
                    />

                    {/* NOTA and RECETA stay mounted while switching tabs, so
                        what is typed and not saved yet is kept */}
                    <div hidden={activeTab !== 'nota'}>
                        <NotaClinica
                            key={activeTurn.id}
                            turn={activeTurn}
                            savedNote={notes?.[activeTurn.id] ?? null}
                            antecedents={patientLoaded ? antecedents : null}
                            antecedentsLoading={!patientLoaded}
                            patientId={activeTurn.patient.id}
                            onDirtyChange={(dirty) => {
                                noteDirty.current = dirty;
                            }}
                        />
                    </div>

                    <div hidden={activeTab !== 'receta'}>
                        <RecetaTab
                            key={activeTurn.id}
                            turn={activeTurn}
                            prescription={
                                (prescriptions?.[activeTurn.id] as
                                    | PrescriptionData
                                    | undefined) ?? null
                            }
                            isDischargedTurn={false}
                            onDirtyChange={(dirty) => {
                                prescriptionDirty.current = dirty;
                            }}
                        />
                    </div>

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
                            printUrl={
                                activeTurn.has_studies
                                    ? consulta.estudios.print.url(activeTurn.id)
                                    : null
                            }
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
                        {nextWaiting
                            ? 'Llama al siguiente paciente de la cola o atiende a otro paciente directamente.'
                            : 'No hay pacientes en espera. Puedes atender a un paciente directamente, nuevo o ya registrado.'}
                    </p>
                    <div className="flex flex-wrap justify-center gap-2">
                        {nextWaiting && (
                            <button
                                type="button"
                                onClick={() => callPatient()}
                                className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border-0 bg-primary px-4 font-sans text-sm font-medium text-white"
                            >
                                Llamar a {turnLabel(nextWaiting)} ·{' '}
                                {nextWaiting.patient.full_name}
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => setShowQueue(true)}
                            className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border border-secondary-border bg-secondary-bg px-4 font-sans text-sm font-medium"
                        >
                            ☰ Ver cola de turnos
                        </button>
                        <button
                            type="button"
                            onClick={() => setAttending(true)}
                            className={
                                nextWaiting
                                    ? 'inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border border-secondary-border bg-secondary-bg px-4 font-sans text-sm font-medium'
                                    : 'inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border-0 bg-primary px-4 font-sans text-sm font-medium text-white'
                            }
                        >
                            ＋ Atender paciente
                        </button>
                    </div>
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
