/**
 * Consulta › «Atender paciente»: an existing patient or a new one goes
 * straight into consultation, without the queue.
 */
import React from 'react';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { mockPost, page } = vi.hoisted(() => ({
    mockPost: vi.fn(),
    page: { props: { errors: {} as Record<string, string> } },
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { post: mockPost },
    usePage: () => page,
}));

import AttendPatientDialog from '@/pages/consulta/components/AttendPatientDialog';
import NotaClinica from '@/pages/consulta/components/NotaClinica';
import type { TurnItem } from '@/pages/consulta/types';

beforeEach(() => {
    mockPost.mockReset();
    page.props.errors = {};
    vi.stubGlobal(
        'fetch',
        vi.fn(async () => ({
            ok: true,
            json: async () => [
                {
                    id: 7,
                    full_name: 'Marisol Hernández',
                    document_number: '001-0000000-1',
                },
            ],
        })),
    );
});
afterEach(() => vi.unstubAllGlobals());

const dialog = () => screen.getByRole('dialog', { name: 'Atender paciente' });
const start = () =>
    within(dialog()).getByRole('button', { name: 'Iniciar consulta' });

describe('Atender paciente', () => {
    it('attends an existing patient found by the search', async () => {
        vi.useFakeTimers();
        render(<AttendPatientDialog open onClose={vi.fn()} />);

        expect(start()).toBeDisabled();
        fireEvent.change(
            within(dialog()).getByRole('textbox', { name: 'Buscar paciente' }),
            {
                target: { value: 'Marisol' },
            },
        );
        await act(async () => {
            await vi.advanceTimersByTimeAsync(400);
        });
        vi.useRealTimers();
        fireEvent.click(
            await within(dialog()).findByRole('button', {
                name: /Marisol Hernández/,
            }),
        );
        fireEvent.change(
            within(dialog()).getByLabelText(/Motivo de la consulta/),
            {
                target: { value: 'Control de presión' },
            },
        );
        fireEvent.click(start());

        expect(mockPost).toHaveBeenCalledWith(
            '/consulta/atender',
            { patient_id: 7, notes: 'Control de presión' },
            expect.anything(),
        );
    });

    it('registers a new patient with the data reception asks for', () => {
        render(<AttendPatientDialog open onClose={vi.fn()} />);

        fireEvent.click(
            within(dialog()).getByRole('tab', { name: 'Paciente nuevo' }),
        );
        const fill = (label: RegExp, value: string) =>
            fireEvent.change(within(dialog()).getByLabelText(label), {
                target: { value },
            });
        fill(/^Nombres/, 'Luisa');
        fill(/^Apellidos/, 'Almonte Peña');
        fill(/Número de documento/, '40212345678');
        fill(/Fecha de nacimiento/, '1990-04-12');
        fill(/^Sexo/, 'F');
        expect(start()).toBeDisabled();
        fill(/Teléfono/, '8095551234');
        fireEvent.click(start());

        expect(mockPost).toHaveBeenCalledWith(
            '/consulta/atender',
            expect.objectContaining({
                document_type: 'cedula',
                document_number: '402-1234567-8',
                first_names: 'Luisa',
                last_names: 'Almonte Peña',
                birth_date: '1990-04-12',
                sex: 'F',
                phone: '809-555-1234',
                allergies: null,
            }),
            expect.anything(),
        );
    });

    it('a patient without identification needs no document number', () => {
        render(<AttendPatientDialog open onClose={vi.fn()} />);

        fireEvent.click(
            within(dialog()).getByRole('tab', { name: 'Paciente nuevo' }),
        );
        fireEvent.change(within(dialog()).getByLabelText(/Tipo de documento/), {
            target: { value: 'no_tiene' },
        });

        expect(
            within(dialog()).getByLabelText(/Número de documento/),
        ).toBeDisabled();
    });

    it('shows why the server refused it', () => {
        page.props.errors = {
            doctor_id:
                'Tienes a T-01 · Ana Torres en consulta. Termina esa atención antes de empezar otra.',
            document_number: 'Ya existe un paciente con esta cédula.',
        };
        render(<AttendPatientDialog open onClose={vi.fn()} />);

        expect(within(dialog()).getByText(/Termina esa atención/)).toBeTruthy();
        fireEvent.click(
            within(dialog()).getByRole('tab', { name: 'Paciente nuevo' }),
        );
        expect(
            within(dialog()).getByText(
                'Ya existe un paciente con esta cédula.',
            ),
        ).toBeTruthy();
    });
});

describe('the reason given on arrival', () => {
    const turn = {
        id: 1,
        turn_number: 1,
        turn_order: 10,
        status: 'en_consulta',
        arrived_at: '2026-12-02T20:25:00',
        notes: 'Dolor de cabeza desde ayer',
        patient: {
            id: 3,
            full_name: 'Luisa Almonte Peña',
            age: 36,
            sex: 'F',
            allergies: null,
        },
        doctor: { id: 1, full_name: 'Dr. Demo', specialty: 'Medicina General' },
    } as unknown as TurnItem;
    const antecedents = {
        personales: null,
        quirurgicos: null,
        medicamentos: null,
        familiares: null,
    };

    it('starts the «Motivo de consulta» of a new note', () => {
        render(
            <NotaClinica
                turn={turn}
                antecedents={antecedents as never}
                patientId={3}
            />,
        );

        expect(
            screen.getByDisplayValue('Dolor de cabeza desde ayer'),
        ).toBeTruthy();
    });

    it('a saved note keeps what the doctor wrote', () => {
        render(
            <NotaClinica
                turn={turn}
                savedNote={{ motivo_consulta: 'Cefalea tensional' } as never}
                antecedents={antecedents as never}
                patientId={3}
            />,
        );

        expect(screen.getByDisplayValue('Cefalea tensional')).toBeTruthy();
        expect(
            screen.queryByDisplayValue('Dolor de cabeza desde ayer'),
        ).toBeNull();
    });
});
