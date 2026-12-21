export type PaymentMethod = 'efectivo' | 'transferencia' | 'cheque' | 'tarjeta';

export type ExpenseRow = {
    id: number;
    spent_on: string;
    category: string;
    description: string;
    amount: number;
    payment_method: PaymentMethod;
    payee: string | null;
    reference: string | null;
    note: string | null;
    created_by: string;
    voided: boolean;
};

export type ExpenseFilters = {
    desde: string;
    hasta: string;
    categoria: number | null;
    metodo: PaymentMethod | null;
    q: string;
};

export type Option = { id: number; name: string };

export type GastosProps = {
    expenses: ExpenseRow[];
    totals: {
        total: number;
        count: number;
        by_method: Record<PaymentMethod, number>;
    };
    filters: ExpenseFilters;
    categories: Option[];
    category_items: { id: number; name: string; count: number }[];
    suppliers: Option[];
    methods: Record<PaymentMethod, string>;
    can_manage: boolean;
    /** The clinic's today (Y-m-d) */
    today: string;
    /** The open shift of the user: cash can be paid from it */
    cash: { available: number } | null;
};
