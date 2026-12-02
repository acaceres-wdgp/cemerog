/**
 * Consulta › consultations left open on an earlier day: the doctor sees them
 * and discharges them, which lets Caja bill that day's account.
 */
import React from 'react';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
}));

import UnclosedConsultations from '@/pages/consulta/components/UnclosedConsultations';

const turn = {
    id: 12,
    label: 'T-03',
    patient: 'Rosa María Peña',
    date: '01/12/2026',
};

describe('Consultas sin cerrar', () => {
    it('shows nothing when there are none', () => {
        const { container } = render(<UnclosedConsultations turns={[]} />);
        expect(container.textContent).toBe('');
    });

    it('lists them and opens the discharge of the one picked', () => {
        render(
            <UnclosedConsultations
                turns={[
                    turn,
                    { ...turn, id: 13, label: 'T-07', patient: 'José Tavárez' },
                ]}
            />,
        );

        const alert = screen.getByRole('alert');
        expect(alert.textContent).toContain(
            'Tienes 2 consultas sin cerrar de días anteriores',
        );
        expect(alert.textContent).toContain(
            'Rosa María Peña · T-03 · 01/12/2026',
        );
        expect(alert.textContent).toContain('no se puede facturar');

        fireEvent.click(
            within(alert).getAllByRole('button', { name: 'Dar alta' })[0],
        );
        const dialog = screen.getByRole('dialog');
        expect(dialog.textContent).toContain('Rosa María Peña');
        expect(dialog.textContent).toContain('Turno T-03 · 01/12/2026');
    });
});
