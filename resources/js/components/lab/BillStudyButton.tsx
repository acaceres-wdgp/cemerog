import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import ConfirmDialog from '@/components/cemerog/ConfirmDialog';
import { formatMoney } from '@/lib/money';

/**
 * «Facturar» a study «Indicado» from Consulta (lab or imaging), after
 * confirming: an invoice with only those studies and the results code;
 * paid in Caja (ADR-030).
 */
export default function BillStudyButton({
    url,
    patient,
    number,
    total,
    studies,
    className,
}: {
    url: string;
    patient: string;
    number: string;
    /** In centavos */
    total: number;
    studies: string[];
    className: string;
}) {
    const [open, setOpen] = useState(false);
    const [sending, setSending] = useState(false);

    const bill = () => {
        setSending(true);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setOpen(false),
                onFinish: () => setSending(false),
            },
        );
    };

    return (
        <>
            <button
                type="button"
                onClick={(e) => {
                    e.stopPropagation();
                    setOpen(true);
                }}
                className={className}
            >
                Facturar
            </button>
            <ConfirmDialog
                open={open}
                onOpenChange={setOpen}
                title="Facturar orden"
                description={`${patient} · ${number}`}
                confirmLabel="Facturar"
                onConfirm={bill}
                isLoading={sending}
            >
                <p className="m-0 text-[14px] text-text-body">
                    Se emite una factura solo con{' '}
                    {studies.length === 1 ? 'este estudio' : 'estos estudios'}{' '}
                    por <strong>{formatMoney(total)}</strong>, con el código
                    para ver los resultados en línea. El cobro se registra en
                    Caja.
                </p>
                <p className="m-0 mt-1 text-[13px] text-text-secondary">
                    {studies.join(' · ')}
                </p>
            </ConfirmDialog>
        </>
    );
}
