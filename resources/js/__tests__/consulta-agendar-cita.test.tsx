/**
 * Consulta › «Agendar cita»: the doctor books the next appointment of the
 * patient being attended.
 */
import React from 'react';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { addDays, format } from 'date-fns';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { mockPost, page } = vi.hoisted(() => ({
    mockPost: vi.fn(),
    page: { props: { errors: {} as Record<string, string> } },
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: mockPost },
    usePage: () => page,
}));

import ScheduleAppointmentDialog from '@/pages/consulta/components/ScheduleAppointmentDialog';

beforeEach(() => {
    mockPost.mockReset();
    page.props.errors = {};
});

const dialog = () => screen.getByRole('dialog', { name: 'Agendar cita' });
const submit = () =>
    within(dialog()).getByRole('button', { name: 'Agendar cita' });
const renderDialog = (upcoming = [] as never[]) =>
    render(
        <ScheduleAppointmentDialog
            open
            onClose={vi.fn()}
            url="/consulta/turnos/7/cita"
            subtitle="Luisa Almonte · con Dr. Franklin Rodríguez"
            upcoming={upcoming}
        />,
    );

describe('Agendar cita desde Consulta', () => {
    it('books a follow-up a week from today with one click', () => {
        renderDialog();

        expect(within(dialog()).getByText(/Luisa Almonte/)).toBeTruthy();
        expect(submit()).toBeDisabled();
        fireEvent.click(
            within(dialog()).getByRole('button', { name: 'En 1 semana' }),
        );
        fireEvent.change(within(dialog()).getByLabelText(/Hora/), {
            target: { value: '10:30' },
        });
        fireEvent.change(within(dialog()).getByLabelText(/Notas/), {
            target: { value: 'Traer glucosa' },
        });
        fireEvent.click(submit());

        expect(mockPost).toHaveBeenCalledWith(
            '/consulta/turnos/7/cita',
            {
                appointment_date: format(addDays(new Date(), 7), 'yyyy-MM-dd'),
                appointment_time: '10:30',
                type: 'seguimiento',
                notes: 'Traer glucosa',
            },
            expect.anything(),
        );
    });

    it('a date typed by hand, without time, is fine', () => {
        renderDialog();

        fireEvent.change(within(dialog()).getByLabelText(/Fecha/), {
            target: { value: '2027-01-15' },
        });
        fireEvent.change(within(dialog()).getByLabelText(/Tipo/), {
            target: { value: 'consulta' },
        });
        fireEvent.click(submit());

        expect(mockPost).toHaveBeenCalledWith(
            '/consulta/turnos/7/cita',
            {
                appointment_date: '2027-01-15',
                appointment_time: null,
                type: 'consulta',
                notes: null,
            },
            expect.anything(),
        );
    });

    it('shows the appointments the patient already has', () => {
        renderDialog([
            {
                id: 1,
                date: '20/12/2026',
                time: null,
                doctor: 'Dra. Ana Guzmán',
                type: 'Consulta',
            },
        ] as never[]);

        const list = within(dialog()).getByRole('region', {
            name: 'Próximas citas',
        });
        expect(list.textContent).toContain('Ya tiene una cita agendada');
        expect(list.textContent).toContain(
            '20/12/2026 · Consulta · Dra. Ana Guzmán',
        );
    });

    it('shows why the server refused it', () => {
        page.props.errors = {
            appointment_date: 'El paciente ya tiene una cita contigo ese día.',
        };
        renderDialog();

        expect(
            within(dialog()).getByText(
                'El paciente ya tiene una cita contigo ese día.',
            ),
        ).toBeTruthy();
    });
});
