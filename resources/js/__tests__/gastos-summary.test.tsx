import React from 'react';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: vi.fn(), get: vi.fn(), put: vi.fn(), delete: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
}));

import GastosIndex from '@/pages/gastos/index';
import type { GastosProps } from '@/pages/gastos/types';

const props: GastosProps = {
    expenses: [],
    totals: {
        total: 5100000,
        count: 3,
        by_method: { efectivo: 0, transferencia: 0, cheque: 0, tarjeta: 0 },
    },
    summary: {
        months: ['2026-11', '2026-12'],
        rows: [
            {
                category: 'Nómina',
                by_month: { '2026-11': 5000000, '2026-12': 0 },
                total: 5000000,
            },
            {
                category: 'Limpieza',
                by_month: { '2026-11': 85000, '2026-12': 15000 },
                total: 100000,
            },
        ],
        by_month: { '2026-11': 5085000, '2026-12': 15000 },
        total: 5100000,
    },
    filters: {
        desde: '2026-11-01',
        hasta: '2026-12-21',
        categoria: 5,
        metodo: null,
        q: '',
    },
    categories: [{ id: 5, name: 'Limpieza' }],
    category_items: [],
    suppliers: [],
    methods: {
        efectivo: 'Efectivo de caja',
        transferencia: 'Transferencia',
        cheque: 'Cheque',
        tarjeta: 'Tarjeta',
    },
    can_manage: true,
    today: '2026-12-21',
    cash: null,
};

describe('Gastos: resumen por categoría y Excel', () => {
    it('shows each category month by month', () => {
        render(<GastosIndex {...props} />);
        fireEvent.click(screen.getByRole('button', { name: 'Por categoría' }));

        const table = screen.getByRole('table', {
            name: 'Gastos por categoría',
        });
        const headers = within(table)
            .getAllByRole('columnheader')
            .map((h) => h.textContent);
        expect(headers).toEqual([
            'Categoría',
            'Nov. 2026',
            'Dic. 2026',
            'Total',
        ]);
        const rows = within(table).getAllByRole('row');
        expect(rows[1].textContent).toContain('Nómina');
        expect(rows[1].textContent).toContain('RD$50,000.00');
        expect(rows[2].textContent).toContain('RD$850.00');
        expect(rows[3].textContent).toContain('RD$51,000.00');
    });

    it('exports what is on screen', () => {
        render(<GastosIndex {...props} />);
        expect(
            screen
                .getByRole('link', { name: /Exportar a Excel/ })
                .getAttribute('href'),
        ).toBe(
            '/gastos/exportar?desde=2026-11-01&hasta=2026-12-21&categoria=5',
        );
    });
});
