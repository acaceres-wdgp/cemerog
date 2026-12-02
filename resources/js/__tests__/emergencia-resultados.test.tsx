/**
 * Emergencia › «Laboratorio e imágenes»: the results show up by themselves
 * when the lab validates or imaging signs, and can be printed from there.
 */
import React from 'react';
import { render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { mockSuccess } = vi.hoisted(() => ({ mockSuccess: vi.fn() }));

vi.mock('sonner', async (importOriginal) => ({
    ...(await importOriginal<typeof import('sonner')>()),
    toast: Object.assign(vi.fn(), {
        success: mockSuccess,
        info: vi.fn(),
        error: vi.fn(),
    }),
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
}));

import type { ImagingOrderWithReport } from '@/components/img/types';
import type { LabOrderSummary } from '@/components/lab/types';
import LabOrdersCard from '@/pages/emergencia/components/detail/LabOrdersCard';

const pendingLab: LabOrderSummary = {
    id: 3,
    number: 'L-0003',
    status: 'muestra',
    ordered_at: '02/12/2026',
    ordered_time: '9:27 PM',
    ordered_iso: '2026-12-02T21:27:00',
    tests: ['Hemograma completo'],
    total: 80000,
    indication: null,
    cancel_reason: null,
    validated_at: null,
    results: [],
};
const readyLab: LabOrderSummary = {
    ...pendingLab,
    status: 'validada',
    validated_at: '02/12/2026 9:50 PM',
    results: [
        {
            test: 'Hemograma completo',
            name: 'Leucocitos',
            value: '11.8',
            reference: '4.5 – 11 ×10³/µL',
            out_of_range: true,
        },
    ],
};
const pendingImg: ImagingOrderWithReport = {
    id: 5,
    number: 'I-0003',
    name: 'Radiografía de tórax PA',
    modality: 'RX',
    status: 'realizado',
    price: 120000,
    ordered_at: '02/12/2026',
    ordered_date: '02/12/2026',
    ordered_time: '9:27 PM',
    origin: 'emergencia',
    doctor: null,
    indication: null,
    cancel_reason: null,
    files_count: 0,
    report: null,
};
const readyImg: ImagingOrderWithReport = {
    ...pendingImg,
    status: 'listo',
    report: {
        number: 'I-0003',
        name: 'Radiografía de tórax PA',
        findings: 'Campos pulmonares sin infiltrados.',
        conclusion: 'Tórax sin alteraciones agudas.',
        signed_at: '02/12/2026 9:55 PM',
        signed_by: 'Demo Imágenes',
        attachments: [],
    },
};

const card = (
    orders: LabOrderSummary[],
    imagingOrders: ImagingOrderWithReport[],
) => (
    <LabOrdersCard
        subtitle="Rosa Peña · E-000001"
        orderUrl="/emergencia/1/estudios"
        orders={orders}
        imagingOrders={imagingOrders}
        catalog={[]}
        active
        live
    />
);
const region = () =>
    screen.getByRole('region', { name: 'Laboratorio e imágenes' });

describe('Resultados en Emergencia', () => {
    beforeEach(() => mockSuccess.mockClear());

    it('tells how many studies are ready and how many are pending', () => {
        render(card([readyLab], [pendingImg]));

        expect(
            within(region()).getByText(/1 listo · 1 en proceso/),
        ).toBeTruthy();
        expect(within(region()).getByText(/se actualizan solos/)).toBeTruthy();
    });

    it('announces the results that arrive while the screen is open, not the ones already there', () => {
        const { rerender } = render(card([pendingLab], [pendingImg]));
        expect(mockSuccess).not.toHaveBeenCalled();
        expect(within(region()).queryByText('Nuevo')).toBeNull();

        rerender(card([readyLab], [pendingImg]));
        expect(mockSuccess).toHaveBeenCalledWith(
            'Resultados listos: Hemograma completo',
        );
        expect(within(region()).getAllByText('Nuevo')).toHaveLength(1);
        expect(within(region()).getByText('11.8 *')).toBeTruthy();

        rerender(card([readyLab], [readyImg]));
        expect(mockSuccess).toHaveBeenLastCalledWith(
            'Resultados listos: Radiografía de tórax PA',
        );
        expect(within(region()).getAllByText('Nuevo')).toHaveLength(2);
        expect(
            within(region()).getByText('Tórax sin alteraciones agudas.'),
        ).toBeTruthy();
        // A later reload with nothing new does not announce again
        rerender(card([readyLab], [readyImg]));
        expect(mockSuccess).toHaveBeenCalledTimes(2);
    });

    it('nothing is announced for results already there when the screen opens', () => {
        render(card([readyLab], [readyImg]));

        expect(mockSuccess).not.toHaveBeenCalled();
        expect(within(region()).queryByText('Nuevo')).toBeNull();
    });

    it('prints the results that are ready', () => {
        render(
            card(
                [readyLab, { ...pendingLab, id: 4, number: 'L-0004' }],
                [readyImg],
            ),
        );

        const links = within(region()).getAllByRole('link', {
            name: /Imprimir/,
        });
        expect(links.map((a) => a.getAttribute('href'))).toEqual([
            '/laboratorio/ordenes/3/imprimir',
            '/imagenes/ordenes/5/imprimir',
        ]);
        expect(links[0].getAttribute('target')).toBe('_blank');
    });
});
