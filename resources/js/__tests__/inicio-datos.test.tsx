/**
 * Inicio: the summary of the day comes from the server, not fixed samples.
 */
import React from 'react';
import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

const page = vi.hoisted(() => ({
    props: {
        permissions: [
            'module.inicio.access',
            'module.tablero.access',
            'module.citas.access',
            'module.caja.access',
        ] as string[],
    },
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => page,
}));

import InicioIndex from '@/pages/inicio/index';

const props = {
    greeting: 'Buenos días, Ana',
    date_label: 'jueves, 17/12/2026',
    stats: {
        attentions: 3,
        attentions_trend: 50,
        waiting: 1,
        billed: 150000,
        billed_trend: -20,
        pending: 100000,
    },
    latest_attentions: [
        {
            id: 7,
            label: 'T-07',
            patient: 'Juan Pérez',
            age: 28,
            reason: 'Dolor de pecho',
            doctor: 'Dra. Sofía Castro',
            time: '9:05 AM',
            status: 'espera' as const,
        },
        {
            id: 6,
            label: 'T-06',
            patient: 'María García',
            age: null,
            reason: null,
            doctor: 'Dr. Pedro Guzmán',
            time: '8:00 AM',
            status: 'atendido' as const,
        },
    ],
    appointments: [
        {
            id: 1,
            time: '10:00 AM',
            patient: 'Ana Prueba',
            doctor: 'Dr. Pedro Guzmán',
            specialty: 'Medicina general',
            status: 'confirmada' as const,
        },
    ],
};

describe('Inicio con datos reales', () => {
    it('greets and dates with what the server sends', () => {
        render(<InicioIndex {...props} />);

        expect(screen.getByRole('heading', { level: 1 }).textContent).toBe(
            'Buenos días, Ana',
        );
        expect(
            screen.getByText('Resumen del día · jueves, 17/12/2026'),
        ).toBeTruthy();
    });

    it('shows the cards with their numbers and trends', () => {
        render(<InicioIndex {...props} />);

        const text = document.body.textContent ?? '';
        expect(text).toContain('Atenciones hoy3');
        expect(text).toContain('▲ 50% vs ayer');
        expect(text).toContain('En espera1');
        expect(text).toContain('RD$1,500.00');
        expect(text).toContain('▼ 20% vs ayer');
        expect(text).toContain('RD$1,000.00');
    });

    it('without money access the money cards are not shown', () => {
        render(
            <InicioIndex
                {...props}
                stats={{ ...props.stats, billed: null, pending: null }}
            />,
        );

        expect(screen.queryByText('Facturado hoy')).toBeNull();
        expect(screen.queryByText('Pendiente de cobro')).toBeNull();
    });

    it('lists the latest attentions and the appointments of today', () => {
        render(<InicioIndex {...props} />);

        const latest = screen.getByRole('region', {
            name: 'Últimas atenciones del día',
        });
        const rows = within(latest).getAllByRole('row').slice(1);
        expect(rows[0].textContent).toContain('T-07');
        expect(rows[0].textContent).toContain('Juan Pérez');
        expect(rows[0].textContent).toContain('Dolor de pecho');
        expect(rows[0].textContent).toContain('En espera');
        expect(rows[1].textContent).toContain('Atendido');

        const today = screen.getByRole('region', { name: 'Citas de hoy' });
        expect(today.textContent).toContain('10:00 AM');
        expect(today.textContent).toContain('Ana Prueba');
        expect(today.textContent).toContain('Confirmada');
    });

    it('an empty day says so, without sample data', () => {
        render(
            <InicioIndex {...props} latest_attentions={[]} appointments={[]} />,
        );

        expect(screen.getByText('Aún no hay atenciones hoy.')).toBeTruthy();
        expect(screen.getByText('No hay citas para hoy.')).toBeTruthy();
        expect(document.body.textContent).not.toContain('María García López');
        expect(document.body.textContent).not.toContain('A-MG01');
    });
});
