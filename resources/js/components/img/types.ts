export type ImagingStatus =
    | 'ordenada'
    | 'facturada'
    | 'realizado'
    | 'borrador'
    | 'listo'
    | 'entregado'
    | 'cancelada'
    // Indicated from Consulta, never billed, after 30 days
    | 'vencida';

export type ImagingPatient = {
    id: number;
    full_name: string;
    age: number | null;
    sex: string;
    document_number: string | null;
};

export type ImagingOrderSummary = {
    id: number;
    number: string;
    name: string;
    modality: string;
    status: ImagingStatus;
    price: number;
    ordered_at: string;
    ordered_date: string;
    ordered_time: string;
    origin: string;
    doctor: string | null;
    indication: string | null;
    cancel_reason: string | null;
    files_count: number;
    /** «Indicada» from Consulta: imaging bills it before the study */
    needs_billing?: boolean;
    /** The invoice of a study billed before it is done */
    invoice?: { id: number; number: string } | null;
};

export type ImagingAttachmentItem = {
    id: number;
    name: string;
    size: number;
    is_image: boolean;
};

export type ImagingOrderDetail = ImagingOrderSummary & {
    findings: string | null;
    conclusion: string | null;
    performed_at: string | null;
    signed_at: string | null;
    signed_by: string | null;
    editable: boolean;
    attachments: ImagingAttachmentItem[];
};

const pill = (tone: string) =>
    `${tone} bg-[var(--state-bg)] text-[var(--state-text)]`;

/** Label and colour of each status, as in the design */
export const IMG_STATUS: Record<
    ImagingStatus,
    { label: string; pill: string }
> = {
    ordenada: { label: 'Indicada', pill: pill('state-espera') },
    facturada: { label: 'Facturada', pill: pill('state-cita-confirmada') },
    realizado: { label: 'Realizado', pill: pill('state-consulta') },
    borrador: {
        label: 'Informe en redacción',
        pill: pill('state-internado'),
    },
    listo: { label: 'Informe listo', pill: 'bg-accent-bg text-accent-fg' },
    entregado: { label: 'Completado', pill: pill('state-cancelada') },
    cancelada: { label: 'Cancelada', pill: pill('state-cancelada') },
    vencida: { label: 'Vencida', pill: pill('state-cancelada') },
};

/** Still waiting for the study or its report */
export const isImagingPending = (s: ImagingStatus) =>
    s === 'ordenada' ||
    s === 'facturada' ||
    s === 'realizado' ||
    s === 'borrador';

/** «1.2 MB» */
export function fileSize(bytes: number): string {
    if (bytes < 1024 * 1024)
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

export type ImagingReport = {
    number: string;
    name: string;
    findings: string | null;
    conclusion: string | null;
    signed_at: string | null;
    signed_by: string | null;
    attachments: { id: number; name: string; is_image: boolean }[];
};

/** As listed in Consulta and Emergencia: with the report once signed */
export type ImagingOrderWithReport = ImagingOrderSummary & {
    report: ImagingReport | null;
};
