import type { ResultsAccess } from '@/components/caja/ResultsAccessBox';

export type ChargeRow = {
    id: number;
    date: string | null;
    area: string;
    description: string;
    quantity: number;
    unit_price: number;
    total: number;
    doctor: string | null;
};

export type BillableAccount = {
    id: number;
    service_date: string;
    status: 'abierta' | 'pendiente_facturar' | 'facturada' | 'anulada';
    patient: { id: number; full_name: string; expediente_number: string };
    charges: ChargeRow[];
    total: number;
    /** «En atención»: why it is still open (none: nothing pending) */
    open_reasons?: string[];
    /** «En atención» with nothing pending: caja sends it to billing */
    can_close?: boolean;
    /** Stuck on an earlier day: an administrator closes it by hand */
    admin_closable?: boolean;
};

export type InvoiceStatus = 'pendiente' | 'pagada' | 'anulada';

export type InvoiceSummary = {
    id: number;
    number: string;
    status: InvoiceStatus;
    patient: string;
    issued_at: string;
    total: number;
    paid_amount: number;
    balance: number;
    credit_due_date: string | null;
};

export type PaymentMethod = 'efectivo' | 'tarjeta' | 'transferencia';

export type PaymentRow = {
    method: PaymentMethod;
    amount: number;
    cash_received: number | null;
    change_given: number | null;
    reference: string | null;
};

export type ReceiptRow = {
    id: number;
    number: string;
    created_at: string;
    created_by: string;
    total: number;
    voided: boolean;
    void_reason: string | null;
    payments: PaymentRow[];
};

export const METHOD_LABELS: Record<PaymentMethod, string> = {
    efectivo: 'Efectivo',
    tarjeta: 'Tarjeta',
    transferencia: 'Transferencia',
};

export type InvoiceDetail = Omit<InvoiceSummary, 'patient'> & {
    patient: {
        id: number;
        full_name: string;
        expediente_number: string;
        document_number: string;
    };
    service_date: string;
    issued_by: string;
    subtotal: number;
    discount_type: 'porcentaje' | 'monto' | null;
    discount_value: number | null;
    discount_amount: number;
    discount_reason: string | null;
    credit_note: string | null;
    receipts: ReceiptRow[];
    void_reason: string | null;
    voided_by: string | null;
    voided_at: string | null;
    lines: ChargeRow[];
    /** Lab or imaging: its results portal code (Facturación only) */
    results?: { code: ResultsAccess | null } | null;
};

export type CajaProps = {
    pending_accounts: BillableAccount[];
    accounts_in_care: BillableAccount[];
    invoices: InvoiceSummary[];
    selected_invoice: InvoiceDetail | null;
    can_void: boolean;
    /** Administrators, or whoever was given «Cerrar y anular cuentas atascadas» */
    can_close_accounts?: boolean;
};

export const INVOICE_STATUS_LABELS: Record<InvoiceStatus, string> = {
    pendiente: 'Con balance',
    pagada: 'Pagada',
    anulada: 'Anulada',
};
