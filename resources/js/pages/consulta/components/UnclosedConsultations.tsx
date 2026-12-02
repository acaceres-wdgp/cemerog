import React, { useState } from 'react';
import AlertBanner from '@/components/cemerog/AlertBanner';
import consulta from '@/routes/consulta';
import AltaMedicaModal from './AltaMedicaModal';

export type UnclosedTurn = {
    id: number;
    label: string;
    patient: string;
    /** Day of the visit, dd/MM/yyyy */
    date: string;
};

/**
 * Consultations the doctor left open on an earlier day (a forgotten
 * discharge). Their account stays open in Caja until they are discharged.
 */
export default function UnclosedConsultations({
    turns,
}: {
    turns: UnclosedTurn[];
}) {
    const [discharging, setDischarging] = useState<UnclosedTurn | null>(null);
    if (turns.length === 0) return null;

    return (
        <AlertBanner
            variant="warning"
            title={
                turns.length === 1
                    ? 'Tienes una consulta sin cerrar de un día anterior'
                    : `Tienes ${turns.length} consultas sin cerrar de días anteriores`
            }
        >
            <p className="m-0">
                Su cuenta sigue abierta en Caja y no se puede facturar hasta que
                le des de alta.
            </p>
            <ul className="m-0 mt-2 flex list-none flex-col gap-1.5 p-0">
                {turns.map((t) => (
                    <li
                        key={t.id}
                        className="flex flex-wrap items-center gap-3"
                    >
                        <span>
                            <strong className="text-[var(--alert-title)]">
                                {t.patient}
                            </strong>{' '}
                            · {t.label} · {t.date}
                        </span>
                        <button
                            type="button"
                            onClick={() => setDischarging(t)}
                            className="inline-flex h-8 cursor-pointer items-center rounded-[10px] border border-[var(--alert-border)] bg-white px-3 text-[13px] font-semibold text-[var(--alert-title)]"
                        >
                            Dar alta
                        </button>
                    </li>
                ))}
            </ul>
            {discharging && (
                <AltaMedicaModal
                    open
                    onOpenChange={(o) => !o && setDischarging(null)}
                    patientName={discharging.patient}
                    subtitle={`Turno ${discharging.label} · ${discharging.date}`}
                    url={consulta.discharge.url(discharging.id)}
                    onDischargeSuccess={() => setDischarging(null)}
                />
            )}
        </AlertBanner>
    );
}
