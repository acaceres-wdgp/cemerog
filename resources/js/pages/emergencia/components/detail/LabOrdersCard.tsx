import React, { useEffect, useRef, useState } from 'react';
import { Plus, Printer } from 'lucide-react';
import { toast } from 'sonner';
import ImagingOrderRow from '@/components/img/ImagingOrderRow';
import type { ImagingOrderWithReport } from '@/components/img/types';
import CancelLabOrderDialog from '@/components/lab/CancelLabOrderDialog';
import LabResultsList from '@/components/lab/LabResultsList';
import LabStatusPill from '@/components/lab/LabStatusPill';
import OrderStudiesDialog from '@/components/lab/OrderStudiesDialog';
import type {
    ImagingCatalogItem,
    LabCatalogItem,
    LabOrderSummary,
} from '@/components/lab/types';
import { cn } from '@/lib/utils';
import * as imgOrders from '@/routes/img/orders';
import * as labOrders from '@/routes/lab/orders';
import { cardCls, headCls, secondaryBtn, titleCls } from './card';

/** A green bar on the left marks the results that just arrived */
const NEW_ROW = 'border-l-[3px] border-l-primary pl-[17px]';

const labReady = (o: LabOrderSummary) =>
    (o.status === 'validada' || o.status === 'entregada') &&
    (o.results?.length ?? 0) > 0;
const imgReady = (o: ImagingOrderWithReport) =>
    (o.status === 'listo' || o.status === 'entregado') && o.report !== null;

/** Keys of the orders whose results can be read, to spot the new ones */
function readyKeys(
    orders: LabOrderSummary[],
    imagingOrders: ImagingOrderWithReport[],
): Map<string, string> {
    return new Map([
        ...orders
            .filter(labReady)
            .map((o): [string, string] => [`lab-${o.id}`, o.tests.join(', ')]),
        ...imagingOrders
            .filter(imgReady)
            .map((o): [string, string] => [`img-${o.id}`, o.name]),
    ]);
}

/** «2 listos · 1 en proceso»; cancelled orders do not count */
function summary(
    orders: LabOrderSummary[],
    imagingOrders: ImagingOrderWithReport[],
): string | null {
    const ready = readyKeys(orders, imagingOrders).size;
    const pending =
        orders.filter((o) => o.status !== 'cancelada' && !labReady(o)).length +
        imagingOrders.filter((o) => o.status !== 'cancelada' && !imgReady(o))
            .length;
    const parts = [
        ready > 0 && `${ready} ${ready === 1 ? 'listo' : 'listos'}`,
        pending > 0 && `${pending} en proceso`,
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(' · ') : null;
}

function ReadyMarks({ isNew, href }: { isNew: boolean; href: string }) {
    return (
        <>
            {isNew && (
                <span className="rounded-full bg-primary px-2 py-0.5 text-[11px] font-semibold text-white">
                    Nuevo
                </span>
            )}
            <a
                href={href}
                target="_blank"
                rel="noreferrer"
                className="inline-flex items-center gap-1 text-[12px] font-semibold text-primary hover:underline"
            >
                <Printer className="h-3.5 w-3.5" />
                Imprimir
            </a>
        </>
    );
}

/**
 * Laboratorio e imágenes: orders of this attention and their status. With
 * `live` the screen reloads them every few seconds: results that arrive
 * while it is open are announced and marked «Nuevo».
 */
export default function LabOrdersCard({
    subtitle,
    orderUrl,
    orders,
    catalog,
    imagingCatalog = [],
    imagingOrders = [],
    active,
    live = false,
}: {
    /** «Paciente · número» shown in «Ordenar estudios» */
    subtitle: string;
    /** Where «Ordenar estudios» posts (Emergencia or Internamiento) */
    orderUrl: string;
    orders: LabOrderSummary[];
    catalog: LabCatalogItem[];
    imagingCatalog?: ImagingCatalogItem[];
    imagingOrders?: ImagingOrderWithReport[];
    active: boolean;
    /** The screen reloads the orders by itself */
    live?: boolean;
}) {
    const [ordering, setOrdering] = useState(false);
    const [cancelling, setCancelling] = useState<LabOrderSummary | null>(null);
    const [cancellingImg, setCancellingImg] =
        useState<ImagingOrderWithReport | null>(null);
    // What was already ready when the screen opened is not «new»
    const seen = useRef(new Set(readyKeys(orders, imagingOrders).keys()));
    const [fresh, setFresh] = useState<Set<string>>(new Set());

    useEffect(() => {
        const arrived = [...readyKeys(orders, imagingOrders)].filter(
            ([key]) => !seen.current.has(key),
        );
        if (arrived.length === 0) return;
        arrived.forEach(([key]) => seen.current.add(key));
        setFresh((prev) => new Set([...prev, ...arrived.map(([k]) => k)]));
        toast.success(
            arrived.length === 1
                ? `Resultados listos: ${arrived[0][1]}`
                : `${arrived.length} estudios con resultados listos`,
        );
    }, [orders, imagingOrders]);

    const counts = summary(orders, imagingOrders);
    const caption = [counts, live && 'se actualizan solos']
        .filter(Boolean)
        .join(' · ');

    return (
        <section aria-label="Laboratorio e imágenes" className={cardCls}>
            <div className={headCls}>
                <div>
                    <h2 className={titleCls}>Laboratorio e imágenes</h2>
                    {caption !== '' && (
                        <p className="m-0 text-[13px] text-muted">{caption}</p>
                    )}
                </div>
                {active && (
                    <button
                        type="button"
                        onClick={() => setOrdering(true)}
                        className={secondaryBtn}
                    >
                        <Plus className="h-4 w-4" />
                        Ordenar
                    </button>
                )}
            </div>
            <div className="flex flex-col">
                {orders.length + imagingOrders.length === 0 && (
                    <p className="m-0 px-5 py-5 text-center text-[13px] text-muted">
                        Sin estudios ordenados.
                    </p>
                )}
                {orders.map((o) => (
                    <div
                        key={o.id}
                        className={cn(
                            'border-b border-divider px-5 py-3 last:border-b-0',
                            fresh.has(`lab-${o.id}`) && NEW_ROW,
                        )}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <div className="font-medium text-text-heading">
                                    {o.tests.join(' · ')}
                                </div>
                                <div className="text-[12.5px] text-muted">
                                    {o.number} · {o.ordered_time}
                                    {o.status === 'cancelada' && o.cancel_reason
                                        ? ` · ${o.cancel_reason}`
                                        : ''}
                                </div>
                            </div>
                            <div className="flex flex-none flex-col items-end gap-1">
                                <LabStatusPill status={o.status} />
                                {labReady(o) && (
                                    <ReadyMarks
                                        isNew={fresh.has(`lab-${o.id}`)}
                                        href={labOrders.print.url(o.id)}
                                    />
                                )}
                                {active && o.status === 'ordenada' && (
                                    <button
                                        type="button"
                                        onClick={() => setCancelling(o)}
                                        className="cursor-pointer text-[12px] font-semibold text-error"
                                    >
                                        Cancelar
                                    </button>
                                )}
                            </div>
                        </div>
                        {o.results && o.results.length > 0 && (
                            <div className="mt-2 rounded-[10px] bg-list-row-bg px-3 py-1.5">
                                <LabResultsList results={o.results} />
                            </div>
                        )}
                    </div>
                ))}
                {imagingOrders.map((o) => (
                    <ImagingOrderRow
                        key={`img-${o.id}`}
                        order={o}
                        onCancel={
                            active ? () => setCancellingImg(o) : undefined
                        }
                        aside={
                            imgReady(o) && (
                                <ReadyMarks
                                    isNew={fresh.has(`img-${o.id}`)}
                                    href={imgOrders.print.url(o.id)}
                                />
                            )
                        }
                        className={cn(
                            'border-b border-divider px-5 py-3 last:border-b-0',
                            fresh.has(`img-${o.id}`) && NEW_ROW,
                        )}
                    />
                ))}
            </div>
            {active && (
                <OrderStudiesDialog
                    open={ordering}
                    onOpenChange={setOrdering}
                    subtitle={subtitle}
                    catalog={catalog}
                    imagingCatalog={imagingCatalog}
                    url={orderUrl}
                />
            )}
            {cancellingImg && (
                <CancelLabOrderDialog
                    order={cancellingImg}
                    description={cancellingImg.name}
                    url={imgOrders.cancel.url(cancellingImg.id)}
                    onClose={() => setCancellingImg(null)}
                />
            )}
            {cancelling && (
                <CancelLabOrderDialog
                    order={cancelling}
                    onClose={() => setCancelling(null)}
                />
            )}
        </section>
    );
}
