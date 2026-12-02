/**
 * Laboratorio: an order from Consulta is «Indicada»; the lab bills it,
 * prints its invoice and then takes the sample. Emergencia goes straight
 * to the sample.
 */
import React from 'react';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { mockPost } = vi.hoisted(() => ({ mockPost: vi.fn() }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: mockPost, visit: vi.fn(), get: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
}));

import LabIndex from '@/pages/lab/index';
import type { LabRow } from '@/pages/lab/types';

const row = (
    id: number,
    status: LabRow['status'],
    name: string,
    extra: Partial<LabRow> = {},
): LabRow => ({
    id,
    number: `L-000${id}`,
    status,
    ordered_at: '02/12/2026 08:1' + id,
    ordered_time: '08:1' + id,
    ordered_iso: `2026-12-02T08:1${id}:00-04:00`,
    ordered_date: '02/12/2026',
    tests: ['Glucosa en ayunas'],
    total: 25000,
    indication: null,
    cancel_reason: null,
    origin: 'Consulta',
    doctor: 'Dr. Franklin Rodríguez',
    patient: {
        id,
        full_name: name,
        age: 34,
        sex: 'F',
        document_number: null,
    },
    has_out_of_range: false,
    validated_at: null,
    needs_billing: false,
    invoice: null,
    ...extra,
});

const orders = [
    row(1, 'ordenada', 'Rosa Peña', { needs_billing: true }),
    row(2, 'facturada', 'José Tavárez', {
        invoice: { id: 40, number: 'F-0000040' },
    }),
    row(3, 'ordenada', 'Ana Gómez', { origin: 'Emergencia' }),
];
const counts = { ordenada: 2, facturada: 1 };
const rowOf = (name: string) =>
    screen.getByText(name).closest('tr') as HTMLElement;

describe('Facturar antes de la muestra', () => {
    beforeEach(() => mockPost.mockClear());

    it('says how many are waiting to be billed and to give the sample', () => {
        render(<LabIndex view="hoy" orders={orders} counts={counts} />);

        expect(
            screen.getByText(
                /3 órdenes · 1 por facturar · 2 por tomar muestra/,
            ),
        ).toBeTruthy();
        expect(within(rowOf('Rosa Peña')).getByText('Indicada')).toBeTruthy();
    });

    it('bills an «Indicada» order from Consulta, after confirming', () => {
        render(<LabIndex view="hoy" orders={orders} counts={counts} />);

        const rosa = rowOf('Rosa Peña');
        expect(
            within(rosa).queryByRole('button', { name: 'Tomar muestra' }),
        ).toBeNull();
        fireEvent.click(within(rosa).getByRole('button', { name: 'Facturar' }));
        const dialog = screen.getByRole('dialog', { name: 'Facturar orden' });
        expect(dialog.textContent).toContain('Rosa Peña');
        expect(dialog.textContent).toContain('RD$250.00');
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Facturar' }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/laboratorio/ordenes/1/facturar',
            {},
            expect.anything(),
        );
    });

    it('a billed order prints its invoice and goes to the sample', () => {
        render(<LabIndex view="hoy" orders={orders} counts={counts} />);

        const jose = rowOf('José Tavárez');
        expect(within(jose).getByText('Facturada')).toBeTruthy();
        expect(
            within(jose).getByRole('link', { name: /Imprimir factura/ }),
        ).toHaveAttribute('href', '/facturacion/facturas/40/imprimir');
        fireEvent.click(
            within(jose).getByRole('button', { name: 'Tomar muestra' }),
        );
        expect(mockPost).toHaveBeenCalledWith(
            '/laboratorio/ordenes/2/muestra',
            {},
            expect.anything(),
        );
    });

    it('an emergency order goes straight to the sample', () => {
        render(<LabIndex view="hoy" orders={orders} counts={counts} />);

        const ana = rowOf('Ana Gómez');
        expect(
            within(ana).queryByRole('button', { name: 'Facturar' }),
        ).toBeNull();
        expect(
            within(ana).getByRole('button', { name: 'Tomar muestra' }),
        ).toBeTruthy();
    });
});

describe('Detalle de una orden indicada', () => {
    const detail = (extra: Partial<LabRow>) =>
        ({
            ...row(7, 'ordenada', 'Rosa Peña', extra),
            sample_at: null,
            validated_by: null,
            delivered_at: null,
            can_validate: true,
            categories: [],
            preparations: [],
        }) as never;

    beforeEach(() => mockPost.mockClear());

    it('from Consulta it asks to bill first', async () => {
        const { default: LabShow } = await import('@/pages/lab/show');
        render(<LabShow order={detail({ needs_billing: true })} />);

        expect(
            screen.getByText(/Factúrala para tomar la muestra/),
        ).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: 'Registrar toma de muestra' }),
        ).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Facturar' }));
        expect(
            screen.getByRole('dialog', { name: 'Facturar orden' }),
        ).toBeTruthy();
    });

    it('billed: prints the invoice and registers the sample', async () => {
        const { default: LabShow } = await import('@/pages/lab/show');
        render(
            <LabShow
                order={detail({
                    status: 'facturada',
                    invoice: { id: 40, number: 'F-0000040' },
                })}
            />,
        );

        expect(screen.getByText(/Facturada \(F-0000040\)/)).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'Imprimir factura' }),
        ).toHaveAttribute('href', '/facturacion/facturas/40/imprimir');
        fireEvent.click(
            screen.getByRole('button', { name: 'Registrar toma de muestra' }),
        );
        expect(mockPost).toHaveBeenCalledWith(
            '/laboratorio/ordenes/7/muestra',
            {},
            expect.anything(),
        );
    });
});

describe('Indicadas de días anteriores y vencidas', () => {
    it('an indicated order of an earlier day says how long it has waited', () => {
        const old = row(8, 'ordenada', 'Luis Mejía', {
            needs_billing: true,
            ordered_iso: new Date(Date.now() - 12 * 86_400_000).toISOString(),
        });
        render(
            <LabIndex
                view="hoy"
                orders={[
                    old,
                    row(9, 'ordenada', 'Ana Gómez', {
                        needs_billing: true,
                        ordered_iso: new Date().toISOString(),
                    }),
                ]}
                counts={{ ordenada: 2 }}
            />,
        );

        expect(
            within(rowOf('Luis Mejía')).getByText('hace 12 días'),
        ).toBeTruthy();
        expect(within(rowOf('Ana Gómez')).queryByText(/hace/)).toBeNull();
    });

    it('«Vencida» has its own label', async () => {
        const { default: LabStatusPill } =
            await import('@/components/lab/LabStatusPill');
        const { default: ImgStatusPill } =
            await import('@/components/img/ImgStatusPill');
        render(
            <>
                <LabStatusPill status="vencida" />
                <ImgStatusPill status="vencida" />
            </>,
        );

        expect(screen.getAllByText('Vencida')).toHaveLength(2);
    });
});
