import React from 'react';
import type { EmergencyDetail } from '../../types';
import { cardCls, headCls, titleCls } from './card';

/** «Instrucciones del doctor»: what was ordered when sent from Consulta */
export default function DoctorInstructionsCard({
    emergency,
}: {
    emergency: EmergencyDetail;
}) {
    const text = emergency.doctor_instructions;

    return (
        <section aria-label="Instrucciones del doctor" className={cardCls}>
            <div className={headCls}>
                <div>
                    <h2 className={titleCls}>Instrucciones del doctor</h2>
                    {text && (
                        <p className="m-0 text-[13px] text-muted">
                            {emergency.instructions_from} ·{' '}
                            {emergency.arrived_on}
                        </p>
                    )}
                </div>
            </div>
            {text ? (
                <p className="m-0 px-5 py-4 text-[13.5px] whitespace-pre-line text-text-body">
                    {text}
                </p>
            ) : (
                <p className="m-0 px-5 py-4 text-[13px] text-muted">
                    {emergency.from_consulta
                        ? 'El médico no dejó instrucciones al pasar al paciente a emergencia.'
                        : 'Sin instrucciones: el paciente llegó directo a emergencia.'}
                </p>
            )}
        </section>
    );
}
