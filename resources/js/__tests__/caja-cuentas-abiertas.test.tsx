/**
 * Caja › «En atención»: why an account is still open, and «Pasar a facturar»
 * for the ones with nothing pending.
 */
import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { mockPost } = vi.hoisted(() => ({ mockPost: vi.fn() }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: mockPost, get: vi.fn() },
    usePage: () => ({ props: { errors: {}, cash_shift: null } }),
}));

import AccountPanel from '@/pages/caja/components/AccountPanel';
import type { BillableAccount } from '@/pages/caja/types';

const account: BillableAccount = {
    id: 34,
    service_date: '01/12/2026',
    status: 'abierta',
    patient: { id: 1, full_name: 'Rosa Peña', expediente_number: 'P-00041' },
    charges: [],
    total: 150000,
};

beforeEach(() => mockPost.mockReset());

describe('Cuentas en atención', () => {
    it('tells why the account is still open', () => {
        render(
            <AccountPanel
                canVoid={false}
                account={{
                    ...account,
                    can_close: false,
                    open_reasons: [
                        'Consulta sin alta: T-03 con Dr. Franklin Rodríguez. El médico debe darle de alta en Consulta.',
                    ],
                }}
            />,
        );

        expect(screen.getByText(/Consulta sin alta: T-03/)).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: /Pasar a facturar/ }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: /Emitir factura/ }),
        ).toBeNull();
    });

    it('sends to billing an account with nothing pending', () => {
        render(
            <AccountPanel
                canVoid={false}
                account={{ ...account, can_close: true, open_reasons: [] }}
            />,
        );

        expect(screen.getByText(/no tiene nada pendiente/)).toBeTruthy();
        fireEvent.click(
            screen.getByRole('button', { name: /Pasar a facturar/ }),
        );
        expect(mockPost).toHaveBeenCalledWith(
            '/facturacion/cuentas/34/cerrar',
            {},
            expect.anything(),
        );
    });
});
