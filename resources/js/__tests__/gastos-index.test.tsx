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
});
