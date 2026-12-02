import React from 'react';
import { Head } from '@inertiajs/react';
import PrintablePage from '@/components/cemerog/PrintablePage';
import ClinicHeader, {
    type ClinicInfo,
} from '@/components/cemerog/ClinicHeader';
import { ageLabel } from '@/lib/patient';
import { printFileName } from '@/lib/print';

type Indication = {
    /** dd/MM/yyyy */
    date: string;
    turn_number: number;
    patient: {
        full_name: string;
        age: number | null;
        sex: string;
        document_number: string | null;
    };
    doctor: { name: string; exequatur: string; specialty: string };
    lab: string[];
    imaging: string[];
    clinical_indication: string;
    preparations: string[];
};

function StudyList({ title, items }: { title: string; items: string[] }) {
    if (items.length === 0) return null;

    return (
        <div className="mb-6">
            <div className="mb-2 text-[11px] font-semibold tracking-[.05em] text-muted uppercase">
                {title}
            </div>
            <ol className="m-0 list-none space-y-1.5 p-0">
                {items.map((name, i) => (
                    <li key={`${name}-${i}`} className="flex gap-3 text-[14px]">
                        <span className="w-5 shrink-0 font-semibold text-primary">
                            {i + 1}.
                        </span>
                        <span className="text-text-heading">{name}</span>
                    </li>
                ))}
            </ol>
        </div>
    );
}

/**
 * Consulta › «Imprimir indicación»: the studies the doctor ordered, without
 * prices, so the patient can do them in this clinic or elsewhere.
 */
export default function IndicacionImprimir({
    indication,
    clinic,
}: {
    indication: Indication;
    clinic: ClinicInfo;
}) {
    const { patient, doctor } = indication;
    const isoDate = indication.date.split('/').reverse().join('-');

    return (
        <>
            <Head
                title={printFileName(
                    'Indicacion de estudios',
                    patient.full_name,
                    isoDate,
                )}
            />
            <style>{`@media print { body > *:not(#app) { display: none !important; } #app > *:not(.printable-root) { display: none !important; } }`}</style>
            <div className="printable-root min-h-screen bg-surface py-8 print:min-h-0 print:bg-white print:p-0 print:py-0">
                <div className="mx-auto mb-4 flex w-full max-w-[816px] print:hidden">
                    <button
                        onClick={() => window.print()}
                        className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border-0 bg-primary px-4 font-sans text-sm font-medium text-white"
                    >
                        Imprimir
                    </button>
                </div>
                <PrintablePage showHeader={false}>
                    <div className="mb-6 flex items-start justify-between border-b border-divider pb-5">
                        <ClinicHeader clinic={clinic} />
                        <div className="text-right text-[12.5px]">
                            <div className="font-semibold text-text-heading">
                                Indicación de estudios
                            </div>
                            <div className="text-muted">{indication.date}</div>
                        </div>
                    </div>

                    <div className="mb-6 rounded-[10px] border border-card-border px-[14px] py-[10px]">
                        <div className="flex flex-wrap gap-x-6 gap-y-1 text-[13px]">
                            <span>
                                <span className="text-muted">Paciente: </span>
                                <span className="font-semibold text-text-heading">
                                    {patient.full_name}
                                </span>
                            </span>
                            <span>
                                <span className="text-muted">Edad: </span>
                                <span className="text-text-heading">
                                    {ageLabel(patient.age)} ·{' '}
                                    {patient.sex === 'M'
                                        ? 'Masculino'
                                        : 'Femenino'}
                                </span>
                            </span>
                            {patient.document_number && (
                                <span>
                                    <span className="text-muted">
                                        Documento:{' '}
                                    </span>
                                    <span className="text-text-heading">
                                        {patient.document_number}
                                    </span>
                                </span>
                            )}
                        </div>
                    </div>

                    <StudyList title="Laboratorio" items={indication.lab} />
                    <StudyList title="Imágenes" items={indication.imaging} />

                    {indication.clinical_indication !== '' && (
                        <div className="mb-6 rounded-[10px] border border-divider px-[14px] py-[10px]">
                            <div className="mb-1 text-[11px] font-semibold tracking-[.05em] text-muted uppercase">
                                Indicación clínica
                            </div>
                            <p className="m-0 text-[13.5px] text-text-heading">
                                {indication.clinical_indication}
                            </p>
                        </div>
                    )}

                    {indication.preparations.length > 0 && (
                        <div className="mb-6 text-[13px] text-text-dim">
                            <div className="mb-1 font-semibold text-text-heading">
                                Preparación
                            </div>
                            <ul className="m-0 list-disc space-y-0.5 pl-5">
                                {indication.preparations.map((p) => (
                                    <li key={p}>{p}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <p className="mb-12 text-[12.5px] text-muted">
                        Puede realizarse estos estudios en esta clínica o en el
                        centro de su preferencia.
                    </p>

                    <div className="mt-8 border-t border-divider pt-4 text-[13px]">
                        <div className="font-semibold text-text-heading">
                            {doctor.name}
                        </div>
                        <div className="text-muted">{doctor.specialty}</div>
                        <div className="text-muted">
                            Exequatur: {doctor.exequatur}
                        </div>
                    </div>
                </PrintablePage>
            </div>
        </>
    );
}
