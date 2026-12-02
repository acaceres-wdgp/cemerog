export type LabCatalogItem = {
    id: number;
    code: string;
    name: string;
    category: string;
    price: number;
    preparation: string | null;
};

export type ImagingCatalogItem = {
    id: number;
    code: string;
    name: string;
    modality: string;
    price: number;
    preparation: string | null;
};

/** What «Ordenar estudios» has selected */
export type StudySelection = { lab: number[]; imaging: number[] };

export type LabOrderStatus =
    | 'ordenada'
    | 'facturada'
    | 'muestra'
    | 'ingresado'
    | 'validada'
    | 'entregada'
    | 'cancelada'
    // Indicated from Consulta, never billed, after 30 days
    | 'vencida';

export type LabOrderSummary = {
    id: number;
    number: string;
    status: LabOrderStatus;
    ordered_at: string;
    ordered_time: string;
    /** ISO moment to sort by */
    ordered_iso: string;
    tests: string[];
    total: number;
    indication: string | null;
    cancel_reason: string | null;
    validated_at?: string | null;
    results?: LabResultLine[];
};

export type LabResultLine = {
    test: string;
    name: string;
    value: string | null;
    reference: string;
    out_of_range: boolean;
};

const pill = (tone: string) =>
    `${tone} bg-[var(--state-bg)] text-[var(--state-text)]`;

/** Label, colour and next step of each status, as in the design */
export const LAB_STATUS: Record<
    LabOrderStatus,
    { label: string; pill: string; next: string }
> = {
    // Indicada by the doctor; from Consulta it is billed before the sample
    ordenada: {
        label: 'Indicada',
        pill: pill('state-espera'),
        next: 'Tomar muestra',
    },
    facturada: {
        label: 'Facturada',
        pill: pill('state-cita-confirmada'),
        next: 'Tomar muestra',
    },
    muestra: {
        label: 'Muestra tomada',
        pill: pill('state-consulta'),
        next: 'Ingresar resultados',
    },
    ingresado: {
        label: 'Resultado ingresado',
        pill: pill('state-internado'),
        next: 'Validar',
    },
    validada: {
        label: 'Validada',
        pill: 'bg-accent-bg text-accent-fg',
        next: 'Completar',
    },
    entregada: {
        label: 'Completada',
        pill: pill('state-cancelada'),
        next: 'Ver resultado',
    },
    cancelada: { label: 'Cancelada', pill: pill('state-cancelada'), next: '' },
    vencida: { label: 'Vencida', pill: pill('state-cancelada'), next: '' },
};

/** «hace 12 días» for an order indicated on an earlier day; null for today */
export function waitingLabel(
    ordered: Date,
    now: Date = new Date(),
): string | null {
    const day = (d: Date) =>
        Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()) / 86_400_000;
    const days = Math.round(day(now) - day(ordered));
    if (days < 1) return null;

    return days === 1 ? 'hace 1 día' : `hace ${days} días`;
}
