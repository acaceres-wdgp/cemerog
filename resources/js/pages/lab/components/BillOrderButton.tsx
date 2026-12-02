import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import ConfirmDialog from '@/components/cemerog/ConfirmDialog';
import { formatMoney } from '@/lib/money';
import * as orders from '@/routes/lab/orders';
import type { LabRow } from '../types';

/**
 * «Facturar» an order «Indicada» from Consulta, after confirming: an invoice
 * with only these analyses and the results code; paid in Caja.
 */
export default function BillOrderButton({
    order,
    className,
}: {
    order: LabRow;
    className: string;
}) {
    const [open, setOpen] = useState(false);
    const [sending, setSending] = useState(false);

    const bill = () => {
        setSending(true);
        router.post(
            orders.bill.url(order.id),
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
                description={`${order.patient.full_name} · ${order.number}`}
                confirmLabel="Facturar"
                onConfirm={bill}
                isLoading={sending}
            >
                <p className="m-0 text-[14px] text-text-body">
                    Se emite una factura solo con estos análisis por{' '}
                    <strong>{formatMoney(order.total)}</strong>, con el código
                    para ver los resultados en línea. El cobro se registra en
                    Caja.
                </p>
                <p className="m-0 mt-1 text-[13px] text-text-secondary">
                    {order.tests.join(' · ')}
                </p>
            </ConfirmDialog>
        </>
    );
}
