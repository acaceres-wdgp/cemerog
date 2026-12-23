import React from 'react';
import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { mockPost } = vi.hoisted(() => ({ mockPost: vi.fn() }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: mockPost, get: vi.fn() },
    usePage: () => ({ props: { errors: {} }, flash: {} }),
    Link: ({ children, href }: { children: React.ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
}));

import MedicationSaleBox from '@/pages/inicio/components/MedicationSaleBox';

const AMOXI = {
    id: 7,
    code: 'MED-001',
    name: 'Amoxicilina 500 mg',
    presentation: 'Cápsula',
    price: 2500,
    stock: 40,
    expires_on: null,
};

describe('Venta de medicamentos', () => {
    beforeEach(() => {
        mockPost.mockClear();
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => ({ ok: true, json: async () => [AMOXI] })),
        );
    });
    afterEach(() => vi.unstubAllGlobals());

    const addAmoxi = async () => {
        fireEvent.change(screen.getByLabelText('Buscar medicamento'), {
            target: { value: 'amox' },
        });
        const option = await screen.findByRole('button', {
            name: /Amoxicilina 500 mg/,
        });
        await act(async () => fireEvent.click(option));
    };

    it('sells and charges in cash, with the change', async () => {
        render(<MedicationSaleBox shiftOpen />);
        await addAmoxi();
        fireEvent.change(
            screen.getByLabelText('Cantidad de Amoxicilina 500 mg'),
            {
                target: { value: '21' },
            },
        );
        expect(screen.getByText('Total').parentElement?.textContent).toContain(
            'RD$525.00',
        );
        fireEvent.change(screen.getByLabelText('Comprador (opcional)'), {
            target: { value: 'Juan Pérez' },
        });
        fireEvent.change(screen.getByLabelText('Recibido'), {
            target: { value: '1000' },
        });
        expect(screen.getByText(/Devuelta/).textContent).toContain('RD$475.00');

        fireEvent.click(
            screen.getByRole('button', { name: /Cobrar RD\$525.00/ }),
        );
        expect(mockPost).toHaveBeenCalledWith(
            '/farmacia/ventas',
            {
                buyer: 'Juan Pérez',
                items: [{ id: 7, quantity: 21 }],
                payments: [
                    {
                        method: 'efectivo',
                        amount: 52500,
                        cash_received: 100000,
                        reference: null,
                    },
                ],
            },
            expect.anything(),
        );
    });

    it('does not sell more than the stock, and a transfer needs its number', async () => {
        render(<MedicationSaleBox shiftOpen />);
        await addAmoxi();
        fireEvent.change(
            screen.getByLabelText('Cantidad de Amoxicilina 500 mg'),
            {
                target: { value: '41' },
            },
        );
        expect(screen.getByText('Solo hay 40.')).toBeTruthy();
        const charge = () =>
            screen.getByRole('button', { name: /Cobrar/ }) as HTMLButtonElement;
        expect(charge().disabled).toBe(true);

        fireEvent.change(
            screen.getByLabelText('Cantidad de Amoxicilina 500 mg'),
            {
                target: { value: '2' },
            },
        );
        fireEvent.change(screen.getByLabelText('Forma de pago'), {
            target: { value: 'transferencia' },
        });
        expect(charge().disabled).toBe(true);
        fireEvent.change(screen.getByLabelText('Referencia'), {
            target: { value: 'TRF-1' },
        });
        await waitFor(() => expect(charge().disabled).toBe(false));
    });

    it('without the own shift open it only says so', () => {
        render(<MedicationSaleBox shiftOpen={false} />);
        expect(screen.getByText(/Abre tu turno de caja/)).toBeTruthy();
        expect(screen.queryByLabelText('Buscar medicamento')).toBeNull();
    });
});
