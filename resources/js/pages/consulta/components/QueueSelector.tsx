import React from 'react';
import { cn } from '@/lib/utils';
import { TurnItem } from '../types';

const turnLabel = (t: TurnItem) =>
    `T-${String(t.turn_number).padStart(2, '0')}`;

// ─── Queue Selector ───────────────────────────────────────────────────────────

/**
 * The doctor attends one patient at a time: the patient in consultation can be
 * opened, and only when the attention ends is the next one of the queue called.
 */
export default function QueueSelector({
    turnsEspera,
    turnsConsulta,
    activeTurnId,
    onSelect,
    onCallNext,
}: {
    turnsEspera: TurnItem[];
    turnsConsulta: TurnItem[];
    activeTurnId: number | null;
    onSelect: (turn: TurnItem) => void;
    onCallNext: () => void;
}) {
    const inConsultation = turnsConsulta[0] ?? null;
    const next = turnsEspera[0] ?? null;

    // Why a waiting turn cannot be called, or null when it is the next one
    const blockedReason = (t: TurnItem): string | null => {
        if (inConsultation) {
            return `Termina la atención de ${turnLabel(inConsultation)} (alta, emergencia o ingreso) para llamar al siguiente`;
        }
        if (next && t.id !== next.id) {
            return `Solo puedes llamar al siguiente de la cola (${turnLabel(next)})`;
        }
        return null;
    };

    const all = [...turnsConsulta, ...turnsEspera];
    if (all.length === 0) {
        return (
            <div className="px-5 py-4 text-center text-[13.5px] text-muted">
                No hay pacientes en turno hoy.
            </div>
        );
    }

    return (
        <div className="flex flex-col">
            {all.map((t) => {
                const waiting = t.status !== 'en_consulta';
                const reason = waiting ? blockedReason(t) : null;
                return (
                    <button
                        key={t.id}
                        type="button"
                        onClick={() => (waiting ? onCallNext() : onSelect(t))}
                        disabled={reason !== null}
                        title={reason ?? undefined}
                        className={cn(
                            'flex cursor-pointer items-center gap-3 border-0 border-b border-row-separator px-5 py-[10px] text-left disabled:cursor-not-allowed disabled:opacity-50',
                            t.id === activeTurnId
                                ? 'bg-list-row-bg'
                                : 'bg-white',
                        )}
                    >
                        <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-accent-bg text-[13px] font-bold text-primary">
                            {turnLabel(t)}
                        </span>
                        <div className="min-w-0 flex-1">
                            <div className="text-[13.5px] font-semibold text-text-heading">
                                {t.patient.full_name}
                            </div>
                            <div className="text-[12px] text-muted">
                                {t.doctor.full_name} · {t.doctor.specialty}
                            </div>
                        </div>
                        <span
                            className={cn(
                                'rounded-full px-2 py-[2px] text-[11.5px] font-semibold',
                                t.status === 'en_consulta'
                                    ? 'bg-badge-consulta-bg text-consulta-num'
                                    : 'bg-app-bg text-secondary-fg',
                            )}
                        >
                            {t.status === 'en_consulta'
                                ? 'En consulta'
                                : reason === null
                                  ? 'Llamar'
                                  : 'En espera'}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}
