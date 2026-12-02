import React, { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    lbToKgTimes10,
    feetInchesToCm,
    kgTimes10ToLb,
    cmToFeetInches,
} from '@/lib/units';
import { AntecedentData, NoteFormData, SavedNote, TurnItem } from '../types';
import AntecedentesPanel from './AntecedentesPanel';
import SignosVitales from './SignosVitales';
import DiagnosticoCie10 from './DiagnosticoCie10';

const text = (v: string | number | null) => (v === null ? '' : String(v));

/** The form of a saved note, back in the units the doctor types */
function formOf(note: SavedNote | null): NoteFormData {
    const height = note?.talla ? cmToFeetInches(note.talla) : null;
    return {
        motivo_consulta: text(note?.motivo_consulta ?? null),
        historia_enfermedad: text(note?.historia_enfermedad ?? null),
        examen_fisico: text(note?.examen_fisico ?? null),
        plan_tratamiento: text(note?.plan_tratamiento ?? null),
        presion_arterial: text(note?.presion_arterial ?? null),
        frecuencia_cardiaca: text(note?.frecuencia_cardiaca ?? null),
        frecuencia_respiratoria: text(note?.frecuencia_respiratoria ?? null),
        temp: note?.temp ? String(note.temp / 10) : '',
        saturacion_o2: text(note?.saturacion_o2 ?? null),
        glucemia: text(note?.glucemia ?? null),
        pesoLb: note?.peso ? String(kgTimes10ToLb(note.peso)) : '',
        tallaPies: height ? String(height.ft) : '',
        tallaPulgadas: height ? String(height.inches) : '',
        diagnosticos: note?.diagnosticos ?? [],
    };
}

// ─── Clinical Note Form ───────────────────────────────────────────────────────

/**
 * One note per consultation: it opens with the note already saved for the
 * turn, and saving again updates it. Tells the page whether there are unsaved
 * changes, so they are not discarded without asking.
 */
export default function NotaClinica({
    turn,
    savedNote = null,
    antecedents,
    antecedentsLoading = false,
    patientId,
    onDirtyChange,
}: {
    turn: TurnItem;
    savedNote?: SavedNote | null;
    antecedents: AntecedentData;
    /** The patient's data is still on its way: nothing to show or edit yet */
    antecedentsLoading?: boolean;
    patientId: number;
    onDirtyChange?: (dirty: boolean) => void;
}) {
    const pageErrors = usePage().props.errors as
        | Partial<{ peso: string; talla: string }>
        | undefined;

    // A new note starts with the reason given on arrival
    const [form, setForm] = useState<NoteFormData>(() =>
        savedNote
            ? formOf(savedNote)
            : { ...formOf(null), motivo_consulta: turn.notes ?? '' },
    );
    // What is saved, to know whether there are changes
    const [saved, setSaved] = useState(() => JSON.stringify(form));
    const [dxInput, setDxInput] = useState('');

    const dirty = JSON.stringify(form) !== saved || dxInput.trim() !== '';
    useEffect(() => {
        onDirtyChange?.(dirty);
    }, [dirty]);
    // Leaving the patient: nothing of this note is pending anymore
    useEffect(() => () => onDirtyChange?.(false), []);

    function handleAddDx() {
        const raw = dxInput.trim();
        if (!raw) return;
        const match = raw.match(/^([A-Z]\d{2}(?:\.\d+)?)\s+(.+)$/);
        if (match) {
            setForm((f) => ({
                ...f,
                diagnosticos: [
                    ...f.diagnosticos,
                    { code: match[1], label: match[2] },
                ],
            }));
        } else {
            setForm((f) => ({
                ...f,
                diagnosticos: [...f.diagnosticos, { code: '—', label: raw }],
            }));
        }
        setDxInput('');
    }

    function handleSaveNote() {
        router.post(
            '/consulta',
            {
                patient_id: turn.patient.id,
                doctor_id: turn.doctor.id,
                turn_id: turn.id,
                motivo_consulta: form.motivo_consulta || null,
                historia_enfermedad: form.historia_enfermedad || null,
                examen_fisico: form.examen_fisico || null,
                plan_tratamiento: form.plan_tratamiento || null,
                presion_arterial: form.presion_arterial || null,
                frecuencia_cardiaca: form.frecuencia_cardiaca
                    ? Number(form.frecuencia_cardiaca)
                    : null,
                frecuencia_respiratoria: form.frecuencia_respiratoria
                    ? Number(form.frecuencia_respiratoria)
                    : null,
                temp: form.temp ? Math.round(Number(form.temp) * 10) : null,
                saturacion_o2: form.saturacion_o2
                    ? Number(form.saturacion_o2)
                    : null,
                glucemia: form.glucemia ? Number(form.glucemia) : null,
                // Convert lb → kg×10 for storage
                peso: form.pesoLb ? lbToKgTimes10(Number(form.pesoLb)) : null,
                // Convert ft+in → cm for storage
                talla:
                    form.tallaPies || form.tallaPulgadas
                        ? feetInchesToCm(
                              Number(form.tallaPies) || 0,
                              Number(form.tallaPulgadas) || 0,
                          )
                        : null,
                diagnosticos: form.diagnosticos.length
                    ? form.diagnosticos
                    : null,
            },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['historial', 'historial_patient', 'notes'],
                onSuccess: () => setSaved(JSON.stringify(form)),
            },
        );
    }

    const textareaCls =
        'p-2 px-3 border border-input-border rounded-[10px] outline-none font-sans text-sm resize-y w-full';

    return (
        <div className="flex flex-wrap items-start gap-4">
            {/* Clinical note */}
            <div className="min-w-0 flex-[2_1_520px] rounded-[14px] border border-card-border bg-white">
                <div className="flex items-center justify-between border-b border-divider px-5 py-4">
                    <div className="font-serif text-[16px] font-semibold text-text-heading">
                        Nota clínica
                    </div>
                </div>
                <div className="flex flex-col gap-4 px-5 py-4">
                    {/* Vitals */}
                    <SignosVitales
                        form={form}
                        onChange={(patch) =>
                            setForm((f) => ({ ...f, ...patch }))
                        }
                        errors={pageErrors}
                    />

                    <label className="flex flex-col gap-[6px]">
                        <span className="font-medium">Motivo de consulta</span>
                        <textarea
                            rows={2}
                            className={textareaCls}
                            value={form.motivo_consulta}
                            onChange={(e) =>
                                setForm((f) => ({
                                    ...f,
                                    motivo_consulta: e.target.value,
                                }))
                            }
                        />
                    </label>

                    <label className="flex flex-col gap-[6px]">
                        <span className="font-medium">
                            Historia de la enfermedad actual
                        </span>
                        <textarea
                            rows={3}
                            className={textareaCls}
                            value={form.historia_enfermedad}
                            onChange={(e) =>
                                setForm((f) => ({
                                    ...f,
                                    historia_enfermedad: e.target.value,
                                }))
                            }
                        />
                    </label>

                    <label className="flex flex-col gap-[6px]">
                        <span className="font-medium">Examen físico</span>
                        <textarea
                            rows={2}
                            className={textareaCls}
                            value={form.examen_fisico}
                            onChange={(e) =>
                                setForm((f) => ({
                                    ...f,
                                    examen_fisico: e.target.value,
                                }))
                            }
                        />
                    </label>

                    {/* Diagnóstico CIE-10 */}
                    <DiagnosticoCie10
                        diagnosticos={form.diagnosticos}
                        dxInput={dxInput}
                        onDxInputChange={setDxInput}
                        onAddDx={handleAddDx}
                        onRemoveDx={(i) =>
                            setForm((f) => ({
                                ...f,
                                diagnosticos: f.diagnosticos.filter(
                                    (_, j) => j !== i,
                                ),
                            }))
                        }
                    />

                    <label className="flex flex-col gap-[6px]">
                        <span className="font-medium">Plan</span>
                        <textarea
                            rows={2}
                            className={textareaCls}
                            value={form.plan_tratamiento}
                            onChange={(e) =>
                                setForm((f) => ({
                                    ...f,
                                    plan_tratamiento: e.target.value,
                                }))
                            }
                        />
                    </label>

                    <div className="flex flex-wrap items-center justify-end gap-3 border-t border-divider pt-3">
                        <button
                            onClick={handleSaveNote}
                            className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border-0 bg-primary px-4 font-sans text-sm font-medium text-white"
                        >
                            ✓ Guardar nota
                        </button>
                    </div>
                </div>
            </div>

            {/* Antecedentes */}
            {/* Mounted again when the data arrives, so its form starts with it */}
            <AntecedentesPanel
                key={antecedentsLoading ? 'loading' : 'loaded'}
                loading={antecedentsLoading}
                antecedents={antecedents}
                patientId={patientId}
                turn={turn}
            />
        </div>
    );
}
