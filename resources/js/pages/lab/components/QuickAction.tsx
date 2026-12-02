import React from 'react';
import { Link, router } from '@inertiajs/react';
import { Printer, Receipt } from 'lucide-react';
import { LAB_STATUS } from '@/components/lab/types';
import caja from '@/routes/caja';
import BillStudyButton from '@/components/lab/BillStudyButton';
import * as orders from '@/routes/lab/orders';
import type { LabRow } from '../types';

const btn =
    'inline-flex h-8 cursor-pointer items-center rounded-[10px] border border-secondary-border bg-secondary-bg px-3 text-[13px] font-medium whitespace-nowrap text-text-body hover:bg-accent-bg';
const primaryBtn =
    'inline-flex h-8 cursor-pointer items-center rounded-[10px] border-0 bg-primary px-3 text-[13px] font-medium whitespace-nowrap text-white hover:bg-primary-hover';
const iconBtn =
    'inline-flex h-8 w-8 items-center justify-center rounded-lg border border-card-border bg-white text-text-secondary hover:bg-app-bg';

/**
 * Next step of an order (as in the design) and print. An order «Indicada»
 * from Consulta is billed first; its invoice (with the results code) prints
 * from here.
 */
export default function QuickAction({ order }: { order: LabRow }) {
    const stop = (e: React.MouseEvent) => e.stopPropagation();
    const post = (url: string) => (e: React.MouseEvent) => {
        e.stopPropagation();
        router.post(url, {}, { preserveScroll: true });
    };
    const early = ['ordenada', 'facturada', 'muestra'].includes(order.status);
    const sampleNext =
        (order.status === 'ordenada' && !order.needs_billing) ||
        order.status === 'facturada';

    return (
        <div className="flex justify-end gap-1.5" onClick={stop}>
            {order.needs_billing && order.status === 'ordenada' && (
                <BillStudyButton
                    url={orders.bill.url(order.id)}
                    patient={order.patient.full_name}
                    number={order.number}
                    total={order.total}
                    studies={order.tests}
                    className={primaryBtn}
                />
            )}
            {sampleNext && (
                <button
                    type="button"
                    onClick={post(orders.sample.url(order.id))}
                    className={btn}
                >
                    {LAB_STATUS.ordenada.next}
                </button>
            )}
            {order.status === 'validada' && (
                <button
                    type="button"
                    onClick={post(orders.deliver.url(order.id))}
                    className={btn}
                >
                    {LAB_STATUS.validada.next}
                </button>
            )}
            {['muestra', 'ingresado', 'entregada'].includes(order.status) && (
                <Link
                    href={orders.show.url(order.id)}
                    onClick={stop}
                    className={btn}
                >
                    {LAB_STATUS[order.status].next}
                </Link>
            )}
            {order.invoice && (
                <a
                    href={caja.invoices.print.url(order.invoice.id)}
                    target="_blank"
                    rel="noreferrer"
                    onClick={stop}
                    title={`Imprimir factura ${order.invoice.number}`}
                    aria-label={`Imprimir factura ${order.invoice.number}`}
                    className={iconBtn}
                >
                    <Receipt className="h-4 w-4" />
                </a>
            )}
            {order.status !== 'cancelada' && (
                <a
                    href={orders.print.url(order.id)}
                    target="_blank"
                    rel="noreferrer"
                    onClick={stop}
                    title={early ? 'Imprimir indicación' : 'Imprimir resultado'}
                    aria-label={
                        early ? 'Imprimir indicación' : 'Imprimir resultado'
                    }
                    className={iconBtn}
                >
                    <Printer className="h-4 w-4" />
                </a>
            )}
        </div>
    );
}
