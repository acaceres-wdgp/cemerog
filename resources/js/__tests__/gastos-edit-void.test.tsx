import React from 'react';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { mockPost, mockPut } = vi.hoisted(() => ({
    mockPost: vi.fn(),
    mockPut: vi.fn(),
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: mockPost, get: vi.fn(), put: mockPut, delete: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
}));

import GastosIndex from '@/pages/gastos/index';
import type { ExpenseRow, GastosProps } from '@/pages/gastos/types';

const row = (patch: Partial<ExpenseRow>): ExpenseRow => ({
    id: 1,
    spent_on: '2026-12-21',
    category: 'Limpieza',
    category_id: 5,
    description: 'Cloro',
    amount: 85000,
    payment_method: 'efectivo',
    payee: 'Colmado',
    supplier_id: null,
    reference: null,
    note: null,
    created_by: 'Kenia Marte',
    voided: false,
    void_reason: null,
    can_edit: true,
    can_void: true,
    amount_editable: false,
    ...patch,
});

const props = (expenses: ExpenseRow[], canManage = true): GastosProps => ({
    expenses,
    totals: {
        total: 0,
        count: 0,
        by_method: { efectivo: 0, transferencia: 0, cheque: 0, tarjeta: 0 },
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
        { id: 5, name: 'Limpieza' },
        { id: 8, name: 'Otros' },
    ],
    category_items: [],
    suppliers: [],
    methods: {
        efectivo: 'Efectivo de caja',
        transferencia: 'Transferencia',
        cheque: 'Cheque',
        tarjeta: 'Tarjeta',
    },
    can_manage: canManage,
    today: '2026-12-21',
    cash: { available: 500000 },
});

describe('Gastos: editar y anular', () => {
    beforeEach(() => {
        mockPost.mockClear();
        mockPut.mockClear();
    });

    it('edits what was written; cash keeps its amount', () => {
        render(<GastosIndex {...props([row({})], false)} />);
        fireEvent.click(screen.getByRole('button', { name: 'Editar Cloro' }));

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getByText('Editar gasto')).toBeTruthy();
        expect(
            (within(dialog).getByLabelText(/Monto/) as HTMLInputElement)
                .disabled,
        ).toBe(true);
        fireEvent.change(within(dialog).getByLabelText(/Descripción/), {
            target: { value: 'Cloro y jabón' },
        });
        fireEvent.change(within(dialog).getByLabelText(/Categoría/), {
            target: { value: '8' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Guardar cambios' }),
        );

        expect(mockPut).toHaveBeenCalledWith(
            '/gastos/1',
            expect.objectContaining({
                expense_category_id: 8,
                description: 'Cloro y jabón',
                payee: 'Colmado',
                amount: 85000,
            }),
            expect.anything(),
        );
    });

    it('the administrator also fixes the amount of a transfer', () => {
        render(
            <GastosIndex
                {...props([
                    row({
                        payment_method: 'transferencia',
                        amount_editable: true,
                    }),
                ])}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Editar Cloro' }));
        const dialog = screen.getByRole('dialog');
        fireEvent.change(within(dialog).getByLabelText(/Monto/), {
            target: { value: '900' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Guardar cambios' }),
        );

        expect(mockPut).toHaveBeenCalledWith(
            '/gastos/1',
            expect.objectContaining({ amount: 90000, spent_on: '2026-12-21' }),
            expect.anything(),
        );
    });

    it('voids with a reason', () => {
        render(<GastosIndex {...props([row({})])} />);
        fireEvent.click(screen.getByRole('button', { name: 'Anular Cloro' }));

        const dialog = screen.getByRole('dialog');
        const confirm = within(dialog).getByRole('button', {
            name: 'Anular gasto',
        });
        expect((confirm as HTMLButtonElement).disabled).toBe(true);
        fireEvent.change(within(dialog).getByLabelText(/Motivo/), {
            target: { value: 'Se registró dos veces' },
        });
        fireEvent.click(confirm);

        expect(mockPost).toHaveBeenCalledWith(
            '/gastos/1/anular',
            { reason: 'Se registró dos veces' },
            expect.anything(),
        );
    });

    it('shows a voided expense struck through, with its reason and no actions', () => {
        render(
            <GastosIndex
                {...props([
                    row({
                        voided: true,
                        void_reason: 'Duplicado',
                        can_edit: false,
                        can_void: false,
                    }),
                ])}
            />,
        );
        expect(screen.getByText('Anulado')).toBeTruthy();
        expect(screen.getByText(/Duplicado/)).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: 'Editar Cloro' }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Anular Cloro' }),
        ).toBeNull();
    });
});
