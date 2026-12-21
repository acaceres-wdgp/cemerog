import React from 'react';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { mockPost, mockGet } = vi.hoisted(() => ({
    mockPost: vi.fn(),
    mockGet: vi.fn(),
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: mockPost, get: mockGet, put: vi.fn(), delete: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
}));

import GastosIndex from '@/pages/gastos/index';
import type { GastosProps } from '@/pages/gastos/types';

const extra = (
    category: number,
    supplier: number | null,
    editable: boolean,
) => ({
    category_id: category,
    supplier_id: supplier,
    void_reason: null,
    can_edit: true,
    can_void: true,
    amount_editable: editable,
});

const base: GastosProps = {
    expenses: [
        {
            id: 1,
            spent_on: '2026-12-18',
            category: 'Servicios (luz, agua, teléfono, internet)',
            description: 'Factura de luz',
            amount: 1250000,
            payment_method: 'transferencia',
            payee: 'Edesur',
            reference: 'TRF-88213',
            note: null,
            created_by: 'Ana Admin',
            voided: false,
            ...extra(3, 9, true),
        },
        {
            id: 2,
            spent_on: '2026-12-21',
            category: 'Limpieza',
            description: 'Cloro',
            amount: 85000,
            payment_method: 'efectivo',
            payee: null,
            reference: null,
            note: null,
            created_by: 'Kenia Marte',
            voided: false,
            ...extra(5, null, false),
        },
    ],
    totals: {
        total: 1335000,
        count: 2,
        by_method: {
            efectivo: 85000,
            transferencia: 1250000,
            cheque: 0,
            tarjeta: 0,
        },
    },
    summary: { months: [], rows: [], by_month: {}, total: 0 },
    filters: {
        desde: '2026-12-01',
        hasta: '2026-12-21',
        categoria: null,
        metodo: null,
        q: '',
    },
    categories: [
        { id: 3, name: 'Servicios (luz, agua, teléfono, internet)' },
        { id: 5, name: 'Limpieza' },
    ],
    category_items: [],
    suppliers: [{ id: 9, name: 'Edesur' }],
    methods: {
        efectivo: 'Efectivo de caja',
        transferencia: 'Transferencia',
        cheque: 'Cheque',
        tarjeta: 'Tarjeta',
    },
    can_manage: true,
    today: '2026-12-21',
    cash: { available: 500000 },
};

describe('Gastos', () => {
    beforeEach(() => {
        mockPost.mockClear();
        mockGet.mockClear();
    });

    it('lists the expenses of the period with their total', () => {
        render(<GastosIndex {...base} />);

        expect(screen.getByText('RD$13,350.00')).toBeTruthy();
        const row = screen.getByText('Factura de luz').closest('tr')!;
        expect(within(row).getByText('18/12/2026')).toBeTruthy();
        expect(within(row).getByText(/Edesur/)).toBeTruthy();
        expect(within(row).getByText('Transferencia')).toBeTruthy();
        expect(within(row).getByText('RD$12,500.00')).toBeTruthy();
    });

    it('filters by category', () => {
        render(<GastosIndex {...base} />);

        fireEvent.change(screen.getByLabelText('Categoría'), {
            target: { value: '5' },
        });
        expect(mockGet).toHaveBeenCalledWith(
            expect.stringContaining('categoria=5'),
            {},
            expect.anything(),
        );
    });

    it('records a cash expense', () => {
        render(<GastosIndex {...base} />);

        fireEvent.click(screen.getByRole('button', { name: /Nuevo gasto/ }));
        const dialog = screen.getByRole('dialog');
        expect(
            within(dialog).getByText(/Disponible en caja: RD\$5,000.00/),
        ).toBeTruthy();
        fireEvent.change(within(dialog).getByLabelText(/Categoría/), {
            target: { value: '5' },
        });
        fireEvent.change(within(dialog).getByLabelText(/Descripción/), {
            target: { value: 'Cloro y desinfectante' },
        });
        fireEvent.change(within(dialog).getByLabelText(/Monto/), {
            target: { value: '850' },
        });
        fireEvent.change(within(dialog).getByLabelText(/Pagado a/), {
            target: { value: 'Colmado La Esquina' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Registrar gasto' }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/gastos',
            expect.objectContaining({
                expense_category_id: 5,
                description: 'Cloro y desinfectante',
                amount: 85000,
                payment_method: 'efectivo',
                supplier_id: null,
                payee: 'Colmado La Esquina',
            }),
            expect.anything(),
        );
    });

    it('the administrator pays a supplier by transfer', () => {
        render(<GastosIndex {...base} />);

        fireEvent.click(screen.getByRole('button', { name: /Nuevo gasto/ }));
        const dialog = screen.getByRole('dialog');
        fireEvent.change(within(dialog).getByLabelText(/Forma de pago/), {
            target: { value: 'transferencia' },
        });
        fireEvent.change(within(dialog).getByLabelText(/Suplidor/), {
            target: { value: '9' },
        });
        expect(within(dialog).queryByLabelText(/Pagado a/)).toBeNull();
        fireEvent.change(within(dialog).getByLabelText(/Categoría/), {
            target: { value: '3' },
        });
        fireEvent.change(within(dialog).getByLabelText(/Descripción/), {
            target: { value: 'Luz' },
        });
        fireEvent.change(within(dialog).getByLabelText(/Monto/), {
            target: { value: '12,500' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Registrar gasto' }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/gastos',
            expect.objectContaining({
                payment_method: 'transferencia',
                supplier_id: 9,
                payee: null,
                amount: 1250000,
            }),
            expect.anything(),
        );
    });

    it('caja only pays cash today, and needs its shift open', () => {
        const { unmount } = render(
            <GastosIndex {...base} can_manage={false} />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Nuevo gasto/ }));
        const dialog = screen.getByRole('dialog');
        expect(within(dialog).queryByLabelText(/Forma de pago/)).toBeNull();
        expect(within(dialog).queryByLabelText(/Fecha/)).toBeNull();
        expect(within(dialog).queryByLabelText(/Suplidor/)).toBeNull();
        expect(screen.queryByRole('button', { name: /Categorías/ })).toBeNull();

        unmount();
        render(<GastosIndex {...base} can_manage={false} cash={null} />);
        expect(
            screen.getByRole('button', { name: /Nuevo gasto/ }),
        ).toBeDisabled();
        expect(screen.getByText(/Abre tu turno de caja/)).toBeTruthy();
    });
});
