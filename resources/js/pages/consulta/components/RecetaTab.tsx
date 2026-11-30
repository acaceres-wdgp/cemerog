import React, { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { conflict } from '@/lib/allergy';
import consulta from '@/routes/consulta';
import { TurnItem, PrescriptionData } from '../types';
import { buildInstruction } from '../lib/instructionBuilder';
import { computeQuantity, quantityHint } from '../lib/quantityCalc';
import { thCls } from '../lib/helpers';
import RecetaRow from './RecetaRow';
import AllergyAlert from './AllergyAlert';

// ─── Types ────────────────────────────────────────────────────────────────────

export type RxRow = {
    key: number;
    medication: string;
    route: string;
    dose: string;
    frequency: string;
    duration_days: string;
    is_continuous: boolean;
    quantity: string;
    /** Typed by the doctor (or saved); otherwise it is computed */
    quantity_manual?: boolean;
};

/** Required fields of a medication line, with their labels */
const REQUIRED: [keyof RxRow, string][] = [
    ['medication', 'Medicamento'],
    ['dose', 'Dosis'],
    ['frequency', 'Frecuencia'],
    ['duration_days', 'Duración (días)'],
    ['quantity', 'Cantidad'],
];
const FIELD_LABELS: Record<string, string> = Object.fromEntries(REQUIRED);

/** A line with nothing typed is not part of the prescription */
export function isBlankRow(row: RxRow): boolean {
    return (
        [
            row.medication,
            row.route,
            row.dose,
            row.frequency,
            row.duration_days,
            row.quantity,
        ].every((v) => v.trim() === '') && !row.is_continuous
    );
}

/** Required fields still missing in a line (days only when it is not continuous) */
export function missingFields(row: RxRow): (keyof RxRow)[] {
    if (isBlankRow(row)) return [];
    const positive = (v: string) =>
        /^\d+$/.test(v.trim()) && parseInt(v, 10) >= 1;

    return REQUIRED.map(([field]) => field).filter((field) => {
        if (field === 'duration_days') {
            return !row.is_continuous && !positive(row.duration_days);
        }
        if (field === 'quantity') return !positive(row.quantity);
        return String(row[field]).trim() === '';
    });
}

/** The most a line can prescribe; the server refuses more */
const MAX_QUANTITY = 9999;
const MAX_DAYS = 365;

/** Fields of a line above what can be prescribed, with the reason */
export function overLimit(row: RxRow): [keyof RxRow, string][] {
    const over: [keyof RxRow, string][] = [];
    if (!row.is_continuous && parseInt(row.duration_days, 10) > MAX_DAYS) {
        over.push([
            'duration_days',
            `la duración no puede pasar de ${MAX_DAYS} días`,
        ]);
    }
    if (parseInt(row.quantity, 10) > MAX_QUANTITY) {
        over.push(['quantity', 'la cantidad no puede pasar de 9 999']);
    }
    return over;
}

/**
 * Applies a change to a line. The quantity to dispense is computed from dose,
 * frequency and days; once the doctor types it (or clears it to type another)
 * it stays until another field of the line changes. A typed quantity also
 * stays when the changed line cannot be computed.
 */
function withQuantity(row: RxRow, patch: Partial<RxRow>): RxRow {
    const next = { ...row, ...patch };
    if ('quantity' in patch) return { ...next, quantity_manual: true };
    const computed = computeQuantity(next);
    if (computed === null && next.quantity_manual) return next;

    return {
        ...next,
        quantity: computed === null ? '' : String(computed),
        quantity_manual: false,
    };
}

type Props = {
    turn: TurnItem;
    prescription: PrescriptionData | null;
    isDischargedTurn: boolean;
    /** Whether there are unsaved changes, so they are not discarded without asking */
    onDirtyChange?: (dirty: boolean) => void;
};

/** What a save keeps: the lines with something typed and the instructions */
function savedForm(rows: RxRow[], instructions: string): string {
    return JSON.stringify({
        items: rows
            .filter((row) => !isBlankRow(row))
            .map(({ key: _key, quantity_manual: _manual, ...row }) => row),
        instructions: instructions.trim(),
    });
}

// ─── Allergy helpers ─────────────────────────────────────────────────────────

function findAllergyConflict(
    rows: RxRow[],
    allergies: string | null,
): string | null {
    if (!allergies) return null;
    for (const row of rows) {
        if (row.medication && conflict(allergies, row.medication)) {
            return row.medication;
        }
    }
    return null;
}

// ─── RecetaTab ────────────────────────────────────────────────────────────────

let keyCounter = 2;

export default function RecetaTab({
    turn,
    prescription,
    isDischargedTurn,
    onDirtyChange,
}: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };

    const [rows, setRows] = useState<RxRow[]>(() => {
        if (prescription && prescription.items.length > 0) {
            return prescription.items.map((item) => ({
                key: item.id,
                medication: item.medication,
                route: item.route ?? '',
                dose: item.dose,
                frequency: item.frequency,
                duration_days: item.duration_days?.toString() ?? '',
                is_continuous: item.is_continuous,
                quantity: item.quantity.toString(),
                quantity_manual: true,
            }));
        }
        return [
            {
                key: 1,
                medication: '',
                route: '',
                dose: '',
                frequency: '',
                duration_days: '',
                is_continuous: false,
                quantity: '',
            },
        ];
    });

    const [generalInstructions, setGeneralInstructions] = useState(
        prescription?.general_instructions ?? '',
    );
    // Comes from the server after every save, so it is always the real id
    const savedPrescriptionId = prescription?.id ?? null;
    // What is saved, to know whether there are changes: undoing one, or an
    // empty line, leaves nothing to save
    const [saved, setSaved] = useState(() =>
        savedForm(rows, generalInstructions),
    );
    const isDirty = savedForm(rows, generalInstructions) !== saved;
    useEffect(() => {
        onDirtyChange?.(isDirty);
    }, [isDirty]);
    // Leaving the patient: nothing of this prescription is pending anymore
    useEffect(() => () => onDirtyChange?.(false), []);
    const [isSaving, setIsSaving] = useState(false);
    // Missing fields are shown once the doctor tries to save
    const [triedToSave, setTriedToSave] = useState(false);

    const allergyConflict = findAllergyConflict(rows, turn.patient.allergies);
    const missing = rows.map(missingFields);
    const missingText = triedToSave
        ? rows
              .map((row, i) =>
                  missing[i].length === 0
                      ? null
                      : `${row.medication.trim() || `Medicamento ${i + 1}`}: falta ${missing[
                            i
                        ]
                            .map((f) => FIELD_LABELS[f])
                            .join(', ')}`,
              )
              .filter((line): line is string => line !== null)
        : [];
    const over = rows.map(overLimit);
    const overText = triedToSave
        ? rows.flatMap((row, i) =>
              over[i].map(
                  ([, reason]) =>
                      `${row.medication.trim() || `Medicamento ${i + 1}`}: ${reason}`,
              ),
          )
        : [];
    // A line the server rejected (it should not happen after the check above)
    const serverItemError = Object.keys(errors ?? {})
        .map((key) => key.match(/^items\.(\d+)\.(\w+)$/))
        .find((m) => m !== null);
    const saveError = errors?.allergy
        ? String(errors.allergy)
        : errors?.turn_id
          ? String(errors.turn_id)
          : serverItemError
            ? `No se pudo guardar la receta: revisa ${FIELD_LABELS[serverItemError[2]] ?? serverItemError[2]} del medicamento ${Number(serverItemError[1]) + 1}.`
            : null;

    function updateRow(index: number, patch: Partial<RxRow>) {
        setRows((prev) =>
            prev.map((row, i) =>
                i === index ? withQuantity(row, patch) : row,
            ),
        );
    }

    function addRow() {
        setRows((prev) => [
            ...prev,
            {
                key: keyCounter++,
                medication: '',
                route: '',
                dose: '',
                frequency: '',
                duration_days: '',
                is_continuous: false,
                quantity: '',
            },
        ]);
    }

    function removeRow(index: number) {
        setRows((prev) => prev.filter((_, i) => i !== index));
    }

    function handleSave() {
        if (allergyConflict || isSaving) return;
        setTriedToSave(true);
        if (
            rows.some(
                (row) =>
                    missingFields(row).length > 0 || overLimit(row).length > 0,
            )
        )
            return;
        setIsSaving(true);

        const filled = rows.filter((row) => !isBlankRow(row));
        const payload = {
            general_instructions: generalInstructions || null,
            items: filled.map((row, i) => ({
                position: i + 1,
                medication: row.medication,
                route: row.route || null,
                dose: row.dose,
                frequency: row.frequency,
                duration_days: row.is_continuous
                    ? null
                    : row.duration_days
                      ? parseInt(row.duration_days, 10)
                      : null,
                is_continuous: row.is_continuous,
                quantity: parseInt(row.quantity, 10) || 0,
            })),
        };

        const options = {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => setSaved(savedForm(rows, generalInstructions)),
            onFinish: () => setIsSaving(false),
        };

        if (savedPrescriptionId) {
            router.put(consulta.receta.update.url(turn.id), payload, options);
        } else {
            router.post(consulta.receta.store.url(turn.id), payload, options);
        }
    }

    function handlePrint() {
        if (!savedPrescriptionId) return;
        window.open(consulta.receta.print.url(savedPrescriptionId), '_blank');
    }

    const count = rows.length;
    const countLabel = `${count} medicamentos`;
    const canPrint = !!savedPrescriptionId && !isDirty;
    const statusLabel = isDirty
        ? 'Sin guardar'
        : savedPrescriptionId
          ? 'Guardado'
          : 'Sin guardar';
    const canSave = !allergyConflict && !isSaving && !isDischargedTurn;

    return (
        <div className="rounded-[14px] border border-card-border bg-white">
            <div className="flex flex-wrap items-center justify-between gap-3 px-[18px] py-[14px]">
                <div>
                    <div className="font-serif text-[16px] font-semibold text-text-heading">
                        Receta
                    </div>
                    <div className="text-[13px] text-muted">{countLabel}</div>
                </div>
                <div className="flex items-center gap-2 text-[13px]">
                    <span
                        className={cn(
                            'font-medium',
                            statusLabel === 'Guardado'
                                ? 'text-primary'
                                : 'text-muted',
                        )}
                    >
                        {statusLabel}
                    </span>
                </div>
            </div>

            {allergyConflict && <AllergyAlert medication={allergyConflict} />}

            {missingText.length > 0 && (
                <div
                    role="alert"
                    className="mx-[18px] mb-3 rounded-[10px] border border-error bg-error-bg px-[14px] py-[10px] text-[13px] text-error"
                >
                    <div className="font-semibold">
                        Completa los campos requeridos para guardar la receta:
                    </div>
                    <ul className="m-0 mt-1 list-disc pl-5">
                        {missingText.map((line) => (
                            <li key={line}>{line}</li>
                        ))}
                    </ul>
                </div>
            )}

            {overText.length > 0 && (
                <div
                    role="alert"
                    className="mx-[18px] mb-3 rounded-[10px] border border-error bg-error-bg px-[14px] py-[10px] text-[13px] text-error"
                >
                    <div className="font-semibold">
                        Revisa la receta antes de guardarla:
                    </div>
                    <ul className="m-0 mt-1 list-disc pl-5">
                        {overText.map((line) => (
                            <li key={line}>{line}</li>
                        ))}
                    </ul>
                </div>
            )}

            {saveError && (
                <div
                    role="alert"
                    className="mx-[18px] mb-3 rounded-[10px] border border-error bg-error-bg px-[14px] py-[10px] text-[13px] text-error"
                >
                    {saveError}
                </div>
            )}

            <div className="overflow-x-auto">
                <table className="w-full min-w-[820px] border-collapse">
                    <thead>
                        <tr>
                            <th className={cn(thCls, 'w-[28%] pl-[18px]')}>
                                Medicamento
                            </th>
                            <th className={cn(thCls, 'w-[10%]')}>Vía</th>
                            <th className={cn(thCls, 'w-[14%]')}>Dosis</th>
                            <th className={cn(thCls, 'w-[20%]')}>Frecuencia</th>
                            <th className={cn(thCls, 'w-[16%]')}>
                                Duración (días)
                            </th>
                            <th className={cn(thCls, 'w-[8%]')}>Cantidad</th>
                            <th className={cn(thCls, 'w-10')}></th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row, i) => (
                            <RecetaRow
                                key={row.key}
                                row={row}
                                index={i}
                                disabled={isDischargedTurn}
                                invalid={
                                    triedToSave
                                        ? [
                                              ...missing[i],
                                              ...over[i].map(
                                                  ([field]) => field,
                                              ),
                                          ]
                                        : []
                                }
                                quantityComputed={
                                    !row.quantity_manual && row.quantity !== ''
                                }
                                quantityHint={
                                    row.quantity === ''
                                        ? quantityHint(row)
                                        : null
                                }
                                onChange={(patch) => updateRow(i, patch)}
                                onRemove={() => removeRow(i)}
                            />
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="border-b border-divider px-[18px] py-[10px]">
                <button
                    onClick={addRow}
                    disabled={isDischargedTurn}
                    className="inline-flex h-[34px] cursor-pointer items-center gap-2 rounded-[10px] border border-dashed border-accent-border bg-list-row-bg px-3 font-sans text-sm font-semibold text-primary disabled:cursor-not-allowed disabled:opacity-50"
                >
                    + Agregar medicamento
                </button>
            </div>

            <div className="px-[18px] py-3">
                <label className="mb-1 block text-[12px] font-semibold tracking-[.05em] text-muted uppercase">
                    Indicaciones generales
                </label>
                <textarea
                    value={generalInstructions}
                    onChange={(e) => {
                        setGeneralInstructions(e.target.value);
                    }}
                    disabled={isDischargedTurn}
                    rows={3}
                    placeholder="Indicaciones adicionales para el paciente..."
                    className="w-full rounded-[10px] border border-input-border px-[12px] py-[8px] font-sans text-[13.5px] outline-none disabled:bg-surface disabled:text-muted"
                />
            </div>

            <div className="flex justify-end gap-2 border-t border-divider px-[18px] py-3">
                <button
                    onClick={handlePrint}
                    disabled={!canPrint}
                    aria-label="Imprimir receta"
                    className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border border-secondary-border bg-secondary-bg px-4 font-sans text-sm font-medium disabled:cursor-not-allowed disabled:opacity-50"
                >
                    Imprimir receta
                </button>
                <button
                    onClick={handleSave}
                    disabled={!canSave}
                    aria-label="Guardar receta"
                    className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border-0 bg-primary px-4 font-sans text-sm font-medium text-white disabled:cursor-not-allowed disabled:opacity-60"
                >
                    {isSaving ? 'Guardando...' : '✓ Guardar receta'}
                </button>
            </div>
        </div>
    );
}

export { buildInstruction };
