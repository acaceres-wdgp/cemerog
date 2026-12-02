/**
 * Caja › «En atención»: why an account is still open, and «Pasar a facturar»
 * for the ones with nothing pending.
 */
import React from 'react';
import { fireEvent, render, screen, within } from '@testing-library/react';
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

describe('Cerrar cuenta (con permiso)', () => {
    const stuck: BillableAccount = {
        ...account,
        service_date: '03/11/2026',
        can_close: false,
        admin_closable: true,
        open_reasons: [
            'En espera sin atender: T-02 con Dr Martin Francisco. Se marca «No asistió» en el cierre de la noche.',
        ],
    };

    it('only whoever has the permission sees it', () => {
        // An administrator without the permission does not either
        render(<AccountPanel canVoid account={stuck} />);

        expect(
            screen.queryByRole('button', { name: 'Cerrar cuenta' }),
        ).toBeNull();
    });

    it('voids an account that was not attended, with a reason', () => {
        render(
            <AccountPanel canVoid={false} canCloseAccounts account={stuck} />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Cerrar cuenta' }));
        const dialog = screen.getByRole('dialog', { name: 'Cerrar cuenta' });
        const submit = () =>
            within(dialog).getByRole('button', { name: /cuenta$/ });
        expect(submit()).toBeDisabled();

        fireEvent.click(
            within(dialog).getByRole('radio', { name: /Anular la cuenta/ }),
        );
        fireEvent.change(within(dialog).getByLabelText(/Motivo/), {
            target: { value: 'Se fue sin ser atendido' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Anular cuenta' }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/facturacion/cuentas/34/cierre-administrativo',
            { action: 'anular', reason: 'Se fue sin ser atendido' },
            expect.anything(),
        );
    });

    it('not for an account of today or of an emergency', () => {
        render(
            <AccountPanel
                canVoid
                canCloseAccounts
                account={{ ...stuck, admin_closable: false }}
            />,
        );

        expect(
            screen.queryByRole('button', { name: 'Cerrar cuenta' }),
        ).toBeNull();
    });
});
