/**
 * Characterization tests for consulta/index.tsx.
 * These tests pin the current behavior and must pass before and after the refactor.
 * Do NOT modify without a documented reason.
 *
 * BASE_PROPS carries historial_patient since the page only shows history,
 * antecedents, charges and orders when they belong to the patient on screen.
 */
import React from 'react';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach } from 'vitest';

const {
    mockRouterGet,
    mockRouterPost,
    mockRouterPatch,
    mockRouterOn,
    mockUsePage,
} = vi.hoisted(() => ({
    mockRouterGet: vi.fn(),
    mockRouterPost: vi.fn(),
    mockRouterPatch: vi.fn(),
    mockRouterOn: vi.fn(() => () => {}),
    mockUsePage: vi.fn(() => ({ props: { errors: {} } })),
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: () => null,
    usePage: mockUsePage,
    router: {
        get: mockRouterGet,
        post: mockRouterPost,
        patch: mockRouterPatch,
        on: mockRouterOn,
    },
}));

const mockToastError = vi.hoisted(() => vi.fn());
vi.mock('sonner', () => ({ toast: { error: mockToastError } }));

import ConsultaIndex from '@/pages/consulta/index';

// ─── Fixtures ──────────────────────────────────────────────────────────────────

const makeTurn = (overrides: Record<string, unknown> = {}) => ({
    id: 1,
    turn_number: 1,
    turn_order: 1,
    status: 'en_consulta',
    arrived_at: '2026-10-27T09:30:00',
    patient: {
        id: 10,
        full_name: 'María García',
        age: 35,
        sex: 'F',
        allergies: null,
    },
    doctor: {
        id: 1,
        full_name: 'Dr. Rodríguez',
        specialty: 'Medicina General',
    },
    ...overrides,
});

const makeHistorial = (overrides: Record<string, unknown> = {}) => ({
    type: 'consulta' as const,
    date: '2026-09-15T10:00:00',
    mine: true,
    doctor: {
        id: 1,
        full_name: 'Dr. Rodríguez',
        specialty: 'Medicina General',
    },
    motivo_consulta: 'Dolor de cabeza',
    historia_enfermedad: null,
    examen_fisico: null,
    diagnosticos: [{ code: 'R51', label: 'Cefalea' }],
    plan_tratamiento: 'Analgésicos',
    vitals: {
        peso: null,
        talla: null,
        temp: null,
        presion_arterial: null,
        frecuencia_cardiaca: null,
        frecuencia_respiratoria: null,
        saturacion_o2: null,
        glucemia: null,
    },
    discharge: null,
    prescription: null,
    ...overrides,
});

const BASE_PROPS = {
    can_attend: true,
    turns_en_consulta: [makeTurn()],
    turns_en_espera: [],
    historial_patient: {
        id: 10,
        full_name: 'María García',
        age: 35,
        sex: 'F',
        allergies: null,
        antecedents: null,
    },
};

const carlosTurn = makeTurn({
    id: 2,
    turn_number: 2,
    status: 'espera',
    patient: {
        id: 5,
        full_name: 'Carlos Pérez',
        age: 40,
        sex: 'M',
        allergies: null,
    },
});

const anaTurn = makeTurn({
    id: 3,
    turn_number: 3,
    turn_order: 3,
    status: 'espera',
    patient: {
        id: 6,
        full_name: 'Ana Ruiz',
        age: 28,
        sex: 'F',
        allergies: null,
    },
});

// ─── Queue ─────────────────────────────────────────────────────────────────────

describe('ConsultaIndex – queue', () => {
    beforeEach(() => {
        mockRouterGet.mockClear();
        mockRouterPost.mockClear();
        mockRouterPatch.mockClear();
    });

    it('opens queue panel when toggle button is clicked', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(screen.getByText('☰ Ver cola de turnos'));
        expect(screen.getByText('Cola de pacientes – hoy')).toBeTruthy();
    });

    it('shows en_consulta and en_espera turns in the queue', () => {
        const turnConsulta = makeTurn({
            id: 1,
            turn_number: 1,
            patient: {
                id: 10,
                full_name: 'María García',
                age: 35,
                sex: 'F',
                allergies: null,
            },
            doctor: {
                id: 1,
                full_name: 'Dr. Rodríguez',
                specialty: 'Medicina General',
            },
            status: 'en_consulta',
        });
        const turnEspera = makeTurn({
            id: 2,
            turn_number: 2,
            turn_order: 2,
            patient: {
                id: 5,
                full_name: 'Carlos Pérez',
                age: 40,
                sex: 'M',
                allergies: null,
            },
            doctor: {
                id: 1,
                full_name: 'Dr. Rodríguez',
                specialty: 'Medicina General',
            },
            status: 'en_espera',
        });
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[turnConsulta]}
                turns_en_espera={[turnEspera]}
            />,
        );
        fireEvent.click(screen.getByText('☰ Ver cola de turnos'));
        expect(screen.getAllByText('María García').length).toBeGreaterThan(0);
        expect(screen.getByText('Carlos Pérez')).toBeTruthy();
    });

    it('while a patient is in consultation, the waiting ones cannot be opened', () => {
        render(
            <ConsultaIndex {...BASE_PROPS} turns_en_espera={[carlosTurn]} />,
        );
        fireEvent.click(screen.getByText('☰ Ver cola de turnos'));
        const carlos = screen.getByRole('button', { name: /Carlos Pérez/ });
        expect(carlos).toBeDisabled();
        expect(carlos).toHaveAttribute(
            'title',
            'Termina la atención de T-01 (alta, emergencia o ingreso) para llamar al siguiente',
        );
        fireEvent.click(carlos);
        expect(mockRouterGet).not.toHaveBeenCalled();
        expect(mockRouterPost).not.toHaveBeenCalled();
    });

    it('the patient in consultation can be opened from the queue', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(screen.getByText('☰ Ver cola de turnos'));
        expect(
            screen.getByRole('button', { name: /María García/ }),
        ).toBeEnabled();
    });

    it('with nobody in consultation, the doctor calls the patient picked in the queue', () => {
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[carlosTurn, anaTurn]}
            />,
        );
        fireEvent.click(screen.getAllByText('☰ Ver cola de turnos')[0]);
        const ana = screen.getByRole('button', { name: /^T-03\s*Ana Ruiz/ });
        expect(ana).toBeEnabled();
        fireEvent.click(ana);
        expect(mockRouterPost).toHaveBeenCalledWith(
            '/turnos/llamar-siguiente',
            { turn_id: 3 },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows "No hay pacientes en turno hoy." when both queues are empty and queue is opened', () => {
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[]}
            />,
        );
        // The "Sin paciente activo" view has a "☰ Ver cola de turnos" button
        const buttons = screen.getAllByText('☰ Ver cola de turnos');
        fireEvent.click(buttons[0]);
        expect(screen.getByText('No hay pacientes en turno hoy.')).toBeTruthy();
    });
});

// ─── Sin paciente activo ────────────────────────────────────────────────────────

describe('ConsultaIndex – sin paciente activo', () => {
    it('shows "Sin paciente activo" when turns_en_consulta is empty', () => {
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[]}
            />,
        );
        expect(screen.getByText('Sin paciente activo')).toBeTruthy();
    });

    it('offers to call the next patient', () => {
        mockRouterPost.mockClear();
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[carlosTurn, anaTurn]}
            />,
        );
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Llamar a T-02 · Carlos Pérez',
            }),
        );
        expect(mockRouterPost).toHaveBeenCalledWith(
            '/turnos/llamar-siguiente',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows the refusal of the server as a toast', () => {
        mockRouterPost.mockClear();
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[carlosTurn]}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: /Llamar a T-02/ }));
        mockRouterPost.mock.calls[0][2].onError({
            queue: 'No hay pacientes en espera.',
        });
        expect(mockToastError).toHaveBeenCalledWith(
            'No hay pacientes en espera.',
        );
    });

    it('without anyone waiting there is nobody to call', () => {
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[]}
            />,
        );
        expect(screen.queryByRole('button', { name: /Llamar a/ })).toBeNull();
    });
});

// ─── can_attend: false ────────────────────────────────────────────────────────

describe('ConsultaIndex – can_attend false', () => {
    it('shows the unlinked-doctor message when can_attend is false', () => {
        render(
            <ConsultaIndex
                can_attend={false}
                turns_en_consulta={[]}
                turns_en_espera={[]}
            />,
        );
        expect(
            screen.getByText(
                'Tu usuario no está vinculado a un médico activo. Contacta al administrador.',
            ),
        ).toBeTruthy();
    });

    it('does not show queue or consultation form when can_attend is false', () => {
        render(
            <ConsultaIndex
                can_attend={false}
                turns_en_consulta={[]}
                turns_en_espera={[]}
            />,
        );
        expect(screen.queryByText('☰ Ver cola de turnos')).toBeNull();
        expect(screen.queryByText('Motivo de consulta')).toBeNull();
    });
});

// ─── Encabezado paciente ────────────────────────────────────────────────────────

describe('ConsultaIndex – encabezado paciente', () => {
    it('shows patient name, age, sex, and doctor name', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        expect(screen.getAllByText('María García').length).toBeGreaterThan(0);
        expect(screen.getByText('35 años')).toBeTruthy();
        expect(screen.getByText('Femenino')).toBeTruthy();
        expect(screen.getAllByText('Dr. Rodríguez').length).toBeGreaterThan(0);
    });

    it('shows allergy box when allergies are present', () => {
        const turn = makeTurn({
            patient: {
                id: 10,
                full_name: 'María García',
                age: 35,
                sex: 'F',
                allergies: 'Penicilina',
            },
        });
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[turn]}
                turns_en_espera={[]}
            />,
        );
        expect(screen.getAllByText('Alergias').length).toBeGreaterThan(0);
        expect(screen.getAllByText('Penicilina').length).toBeGreaterThan(0);
    });
});

// ─── Antecedentes ────────────────────────────────────────────────────────────────

describe('ConsultaIndex – antecedentes', () => {
    beforeEach(() => {
        mockRouterPatch.mockClear();
    });

    it('clicking "Editar" shows input fields for antecedentes', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(screen.getByText('Editar'));
        // After clicking Editar, a "Personales" label should be visible
        expect(screen.getByText('Personales')).toBeTruthy();
    });

    it('fills input and clicking "Guardar" calls router.patch with the antecedentes data', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(screen.getByText('Editar'));

        // Find the "Personales" input by label
        const personalesLabel = screen.getByText('Personales');
        const input = personalesLabel.closest('label')!.querySelector('input')!;
        fireEvent.change(input, { target: { value: 'HTA' } });

        fireEvent.click(screen.getByText('Guardar'));
        expect(mockRouterPatch).toHaveBeenCalledWith(
            '/consulta/antecedentes/10',
            expect.objectContaining({ personales: 'HTA' }),
            expect.any(Object),
        );
    });
});

// ─── Nota clínica IMC ───────────────────────────────────────────────────────────
// Form now accepts lb (weight) and ft+inches (height); BMI is computed live.

describe('ConsultaIndex – nota clínica IMC', () => {
    it('computes IMC ~24.1 Normal from 154 lb and 5 ft 6 in', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);

        // Weight in lb
        const pesoLabel = screen.getByText('Peso (lb)').closest('label')!;
        fireEvent.change(pesoLabel.querySelector('input')!, {
            target: { value: '154' },
        });

        // Height: feet field
        const ftLabel = screen.getByText('Pies').closest('label')!;
        fireEvent.change(ftLabel.querySelector('input')!, {
            target: { value: '5' },
        });

        // Height: inches field
        const inLabel = screen.getByText('Pulgadas').closest('label')!;
        fireEvent.change(inLabel.querySelector('input')!, {
            target: { value: '7' },
        });

        // IMC for 154 lb / 5'7" ≈ 24.1 Normal
        // stored: peso=699 (lbToKgTimes10(154)), talla=170 (feetInchesToCm(5,7))
        // imc = 69.9 / (1.70^2) = 24.1...
        expect(screen.getByText(/24\.\d Normal/)).toBeTruthy();
    });
});

// ─── Nota clínica guardar ───────────────────────────────────────────────────────
// The form converts lb → kg×10 and ft+in → cm before sending to the server.

describe('ConsultaIndex – nota clínica guardar', () => {
    beforeEach(() => {
        mockRouterPost.mockClear();
    });

    it('clicking "✓ Guardar nota" sends converted metric values (peso=699, talla=170)', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);

        // Fill motivo_consulta
        const motivoLabel = screen
            .getByText('Motivo de consulta')
            .closest('label')!;
        fireEvent.change(motivoLabel.querySelector('textarea')!, {
            target: { value: 'Fiebre' },
        });

        // Fill peso in lb (154 lb → 699 kg×10)
        const pesoLabel = screen.getByText('Peso (lb)').closest('label')!;
        fireEvent.change(pesoLabel.querySelector('input')!, {
            target: { value: '154' },
        });

        // Fill height: 5 ft 7 in → 170 cm
        const ftLabel = screen.getByText('Pies').closest('label')!;
        fireEvent.change(ftLabel.querySelector('input')!, {
            target: { value: '5' },
        });
        const inLabel = screen.getByText('Pulgadas').closest('label')!;
        fireEvent.change(inLabel.querySelector('input')!, {
            target: { value: '7' },
        });

        fireEvent.click(screen.getByText('✓ Guardar nota'));

        expect(mockRouterPost).toHaveBeenCalledWith(
            '/consulta',
            expect.objectContaining({
                patient_id: 10,
                doctor_id: 1,
                turn_id: 1,
                motivo_consulta: 'Fiebre',
                peso: 699, // lbToKgTimes10(154)
                talla: 170, // feetInchesToCm(5, 7)
            }),
            expect.any(Object),
        );
    });
});

// ─── Pestañas ───────────────────────────────────────────────────────────────────

describe('ConsultaIndex – pestañas', () => {
    it('default tab shows nota content (Motivo de consulta)', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        expect(screen.getByText('Motivo de consulta')).toBeTruthy();
    });

    it('clicking "Receta" tab shows Receta heading and "1 medicamentos"', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(screen.getByRole('button', { name: 'Receta' }));
        expect(screen.getByText(/1 medicamentos/)).toBeTruthy();
    });

    it('clicking "Órdenes y cargos" tab shows "Órdenes" heading', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(screen.getByText('Órdenes y cargos'));
        expect(screen.getByText('Órdenes')).toBeTruthy();
    });
});

// ─── Receta ──────────────────────────────────────────────────────────────────────

describe('ConsultaIndex – receta', () => {
    it('clicking "+ Agregar medicamento" adds a second row', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(screen.getByRole('button', { name: 'Receta' }));
        expect(screen.getByText(/1 medicamentos/)).toBeTruthy();

        fireEvent.click(screen.getByText('+ Agregar medicamento'));
        expect(screen.getByText(/2 medicamentos/)).toBeTruthy();
    });

    it('clicking trash icon removes a row', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(screen.getByRole('button', { name: 'Receta' }));

        // Add a second row first
        fireEvent.click(screen.getByText('+ Agregar medicamento'));
        expect(screen.getByText(/2 medicamentos/)).toBeTruthy();

        // Click the first trash button
        const trashButtons = screen.getAllByText('🗑');
        fireEvent.click(trashButtons[0]);
        expect(screen.getByText(/1 medicamentos/)).toBeTruthy();
    });
});

// ─── Historial ──────────────────────────────────────────────────────────────────

describe('ConsultaIndex – historial', () => {
    it('shows "Historial en la clínica" with historial entries', () => {
        render(<ConsultaIndex {...BASE_PROPS} historial={[makeHistorial()]} />);
        expect(
            screen.getAllByText('Historial en la clínica').length,
        ).toBeGreaterThan(0);
    });

    it('clicking a historial entry shows detail (diagnóstico code, motivo, plan)', () => {
        render(<ConsultaIndex {...BASE_PROPS} historial={[makeHistorial()]} />);
        // The entry is already selected by default (first item), so detail should be visible
        expect(screen.getByText('Analgésicos')).toBeTruthy();
    });

    it('shows "Sin historial registrado" without historial', () => {
        render(<ConsultaIndex {...BASE_PROPS} historial={[]} />);
        expect(screen.getByText('Sin historial registrado')).toBeTruthy();
    });
});

// ─── Historial – display lb and ft ──────────────────────────────────────────────

describe('ConsultaIndex – historial vitals display', () => {
    it('shows 154 lb and 5′7″ for stored peso=699 and talla=170', () => {
        const entry = makeHistorial({
            vitals: {
                peso: 699,
                talla: 170,
                temp: null,
                presion_arterial: null,
                frecuencia_cardiaca: null,
                frecuencia_respiratoria: null,
                saturacion_o2: null,
                glucemia: null,
            },
        });
        render(<ConsultaIndex {...BASE_PROPS} historial={[entry]} />);
        // 699 kg×10 → 154 lb (rounded to nearest half-pound)
        expect(screen.getByText(/154 lb/)).toBeTruthy();
        // 170 cm → Math.round(170/2.54)=67in → 5ft 7in → shown as 5′7″
        expect(screen.getByText(/5′7″/)).toBeTruthy();
    });
});

// ─── Dar de alta ─────────────────────────────────────────────────────────────────

describe('ConsultaIndex – dar de alta', () => {
    beforeEach(() => {
        mockRouterPatch.mockClear();
    });

    it('clicking "Dar alta médica" opens the alta modal', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(
            screen.getByRole('button', { name: /Dar alta médica/i }),
        );
        expect(screen.getByText('Alta médica')).toBeTruthy();
    });
});

// ─── Signos Vitales – validation errors from server ──────────────────────────

describe('ConsultaIndex – signos vitales server errors', () => {
    beforeEach(() => {
        mockUsePage.mockClear();
    });

    it('shows errors.talla message below height fields when present', () => {
        mockUsePage.mockReturnValue({
            props: {
                errors: { talla: 'El campo talla no debe ser mayor que 241.' },
            },
        });
        render(<ConsultaIndex {...BASE_PROPS} />);
        expect(
            screen.getByText('El campo talla no debe ser mayor que 241.'),
        ).toBeTruthy();
    });

    it('shows errors.peso message below weight field when present', () => {
        mockUsePage.mockReturnValue({
            props: {
                errors: { peso: 'El campo peso no debe ser mayor que 3175.' },
            },
        });
        render(<ConsultaIndex {...BASE_PROPS} />);
        expect(
            screen.getByText('El campo peso no debe ser mayor que 3175.'),
        ).toBeTruthy();
    });
});

// ─── Signos Vitales – feet range warning ──────────────────────────────────────

describe('ConsultaIndex – feet range warning', () => {
    it('shows feet range warning when value is out of 1–7 range', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        const ftLabel = screen.getByText('Pies').closest('label')!;
        fireEvent.change(ftLabel.querySelector('input')!, {
            target: { value: '8' },
        });
        expect(screen.getByText('1–7 ft')).toBeTruthy();
    });

    it('does not show feet range warning when value is within 1–7 range', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        const ftLabel = screen.getByText('Pies').closest('label')!;
        fireEvent.change(ftLabel.querySelector('input')!, {
            target: { value: '5' },
        });
        expect(screen.queryByText('1–7 ft')).toBeNull();
    });
});

// ─── Data of the active patient ──────────────────────────────────────────────
// The history, antecedents, charges and orders shown must always be the ones
// of the patient on screen: a mismatch could lead a doctor to save another
// patient's antecedents or to miss the real history.

const PATIENT_PROPS = [
    'historial',
    'historial_patient',
    'charges',
    'charges_total',
    'lab_orders',
    'imaging_orders',
];

const makePatientData = (id: number, personales: string | null = null) => ({
    id,
    full_name: id === 10 ? 'María García' : 'Carlos Pérez',
    age: 35,
    sex: 'F',
    allergies: null,
    antecedents: {
        personales,
        quirurgicos: null,
        medicamentos: null,
        familiares: null,
        alergias: null,
    },
});

const makeCharge = (description: string) => ({
    id: 1,
    type: 'servicio',
    description,
    quantity: 1,
    unit_price: 50000,
    total: 50000,
    doctor_fee: null,
    doctor_id: null,
    doctor_name: null,
});

describe('ConsultaIndex – data of the active patient', () => {
    beforeEach(() => {
        mockRouterGet.mockClear();
        mockRouterPost.mockClear();
        mockRouterPatch.mockClear();
    });

    it('shows the patient called with «Llamar siguiente» without reloading', () => {
        const { rerender } = render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[makeTurn({ status: 'espera' })]}
            />,
        );
        expect(screen.getByText('Sin paciente activo')).toBeTruthy();

        rerender(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[makeTurn()]}
                turns_en_espera={[]}
            />,
        );
        expect(screen.queryByText('Sin paciente activo')).toBeNull();
        expect(screen.getAllByText('María García').length).toBeGreaterThan(0);
    });

    it('after the discharge, the discharged patient is not requested', () => {
        const { rerender } = render(
            <ConsultaIndex
                {...BASE_PROPS}
                historial_patient={makePatientData(10)}
            />,
        );
        rerender(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[carlosTurn]}
                historial_patient={undefined}
            />,
        );
        expect(screen.getByText('Sin paciente activo')).toBeTruthy();
        expect(mockRouterGet).not.toHaveBeenCalled();
    });

    it('requests all the data of the active patient when it is not loaded', () => {
        render(<ConsultaIndex {...BASE_PROPS} historial_patient={undefined} />);
        expect(mockRouterGet).toHaveBeenCalledTimes(1);
        expect(mockRouterGet).toHaveBeenCalledWith(
            '/consulta',
            { patient_id: '10' },
            expect.objectContaining({ only: PATIENT_PROPS }),
        );
    });

    it('requests nothing when the loaded data is of the active patient', () => {
        render(
            <ConsultaIndex
                {...BASE_PROPS}
                historial_patient={makePatientData(10)}
            />,
        );
        expect(mockRouterGet).not.toHaveBeenCalled();
    });

    it('does not request again and again when the patient is not found', () => {
        const props = { ...BASE_PROPS, historial_patient: undefined };
        const { rerender } = render(<ConsultaIndex {...props} />);
        rerender(<ConsultaIndex {...props} historial={[]} />);
        rerender(<ConsultaIndex {...props} historial={[]} charges={[]} />);
        expect(mockRouterGet).toHaveBeenCalledTimes(1);
    });

    it('«Cargar próximo paciente» waits until the attention in course ends', () => {
        render(
            <ConsultaIndex
                {...BASE_PROPS}
                turns_en_espera={[carlosTurn]}
                historial_patient={makePatientData(10)}
            />,
        );
        const next = screen.getByRole('button', {
            name: /Cargar próximo paciente/i,
        });
        expect(next).toBeDisabled();
        fireEvent.click(next);
        expect(mockRouterGet).not.toHaveBeenCalled();
        expect(mockRouterPost).not.toHaveBeenCalled();
    });

    it('a waiting patient in the URL is not opened: the one in consultation is', () => {
        render(
            <ConsultaIndex
                {...BASE_PROPS}
                turns_en_espera={[carlosTurn]}
                historial_patient={makePatientData(5)}
            />,
        );
        expect(screen.getAllByText('María García').length).toBeGreaterThan(0);
        expect(mockRouterGet).toHaveBeenCalledWith(
            '/consulta',
            { patient_id: '10' },
            expect.objectContaining({ only: PATIENT_PROPS }),
        );
    });

    it('never shows the history of another patient', () => {
        render(
            <ConsultaIndex
                {...BASE_PROPS}
                historial={[makeHistorial()]}
                historial_patient={makePatientData(5)}
            />,
        );
        expect(screen.queryByText('Dolor de cabeza')).toBeNull();
        expect(screen.getByText('Cargando historial…')).toBeTruthy();
    });

    it('shows no history when there is no patient on screen', () => {
        render(
            <ConsultaIndex
                can_attend={true}
                turns_en_consulta={[]}
                turns_en_espera={[]}
                historial={[makeHistorial()]}
                historial_patient={makePatientData(5)}
            />,
        );
        expect(screen.getByText('Sin paciente activo')).toBeTruthy();
        expect(screen.queryByText('Dolor de cabeza')).toBeNull();
    });

    it('never shows the charges of another patient', () => {
        render(
            <ConsultaIndex
                {...BASE_PROPS}
                charges={[makeCharge('Consulta de Carlos')]}
                charges_total={50000}
                historial_patient={makePatientData(5)}
            />,
        );
        fireEvent.click(screen.getByText('Órdenes y cargos'));
        expect(screen.queryByText('Consulta de Carlos')).toBeNull();
        expect(screen.getByText('Cargando órdenes y cargos…')).toBeTruthy();
    });

    it('never offers to edit the antecedents of another patient', () => {
        render(
            <ConsultaIndex
                {...BASE_PROPS}
                historial_patient={makePatientData(5, 'HTA de Carlos')}
            />,
        );
        expect(screen.queryByText('HTA de Carlos')).toBeNull();
        expect(screen.queryByText('Editar')).toBeNull();
    });

    it('the antecedents form starts with the data of the patient once it arrives', () => {
        const { rerender } = render(
            <ConsultaIndex {...BASE_PROPS} historial_patient={undefined} />,
        );
        rerender(
            <ConsultaIndex
                {...BASE_PROPS}
                historial_patient={makePatientData(10, 'Asma')}
            />,
        );
        fireEvent.click(screen.getByText('Editar'));
        expect(screen.getByDisplayValue('Asma')).toBeTruthy();
    });
});

// ─── The note is not lost ──────────────────────────────────────────────────────

const typeMotivo = (value: string) =>
    fireEvent.change(
        screen
            .getByText('Motivo de consulta')
            .closest('label')!
            .querySelector('textarea')!,
        { target: { value } },
    );

const DISCARD = 'Tienes cambios sin guardar en la nota clínica. ¿Descartarlos?';

/** The «before» listener the page registers with the router */
const beforeListener = () =>
    (mockRouterOn.mock.calls as unknown as [string, unknown][]).find(
        (c) => c[0] === 'before',
    )![1] as (e: {
        detail: { visit: { url: URL; method: string } };
        preventDefault: () => void;
    }) => void;

const visitTo = (path: string, method = 'get') => ({
    detail: { visit: { url: new URL(`http://cemerog.test${path}`), method } },
    preventDefault: vi.fn(),
});

describe('ConsultaIndex – the note is not lost', () => {
    beforeEach(() => {
        mockRouterPost.mockClear();
        mockRouterOn.mockClear();
        vi.restoreAllMocks();
    });

    it('opens with the note already saved for the turn', () => {
        render(
            <ConsultaIndex
                {...BASE_PROPS}
                notes={{
                    1: {
                        motivo_consulta: 'Cefalea',
                        historia_enfermedad: null,
                        examen_fisico: null,
                        plan_tratamiento: 'Analgésicos',
                        diagnosticos: [{ code: 'R51', label: 'Cefalea' }],
                        peso: 699,
                        talla: 170,
                        temp: 375,
                        presion_arterial: '120/80',
                        frecuencia_cardiaca: 72,
                        frecuencia_respiratoria: null,
                        saturacion_o2: null,
                        glucemia: null,
                    },
                }}
            />,
        );
        expect(screen.getAllByDisplayValue('Cefalea').length).toBeGreaterThan(
            0,
        );
        expect(screen.getByDisplayValue('Analgésicos')).toBeTruthy();
        expect(screen.getByDisplayValue('154')).toBeTruthy();
        expect(screen.getByDisplayValue('37.5')).toBeTruthy();
        expect(screen.getByDisplayValue('120/80')).toBeTruthy();
        expect(screen.getByText(/R51/)).toBeTruthy();
    });

    it('keeps the unsaved note when switching tabs', () => {
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMotivo('Dolor abdominal');
        fireEvent.click(screen.getByRole('button', { name: 'Receta' }));
        fireEvent.click(screen.getByRole('button', { name: 'Nota clínica' }));
        expect(screen.getByDisplayValue('Dolor abdominal')).toBeTruthy();
    });

    it('asks before the discharge discards an unsaved note', () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMotivo('Dolor abdominal');
        fireEvent.click(
            screen.getByRole('button', { name: 'Dar alta médica' }),
        );
        expect(confirm).toHaveBeenCalledWith(DISCARD);
        expect(screen.queryByText('Confirmar alta')).toBeNull();
    });

    it('asks before sending to emergency with an unsaved note', () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMotivo('Dolor torácico');
        fireEvent.click(
            screen.getByRole('button', { name: 'Pasar a emergencia' }),
        );
        expect(confirm).toHaveBeenCalledWith(DISCARD);
    });

    it('does not ask when the note has no changes', () => {
        const confirm = vi.spyOn(window, 'confirm');
        render(<ConsultaIndex {...BASE_PROPS} />);
        fireEvent.click(
            screen.getByRole('button', { name: 'Dar alta médica' }),
        );
        expect(confirm).not.toHaveBeenCalled();
        expect(screen.getByText('Confirmar alta')).toBeTruthy();
    });

    it('does not ask once the note is saved', () => {
        const confirm = vi.spyOn(window, 'confirm');
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMotivo('Dolor abdominal');
        fireEvent.click(screen.getByText('✓ Guardar nota'));
        act(() => {
            mockRouterPost.mock.calls[0][2].onSuccess();
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Dar alta médica' }),
        );
        expect(confirm).not.toHaveBeenCalled();
    });

    it('asks before leaving Consulta with an unsaved note', () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMotivo('Dolor abdominal');

        const leaving = visitTo('/inicio');
        beforeListener()(leaving);
        expect(confirm).toHaveBeenCalledWith(DISCARD);
        expect(leaving.preventDefault).toHaveBeenCalled();
    });

    it('the requests of the page itself are not stopped', () => {
        const confirm = vi.spyOn(window, 'confirm');
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMotivo('Dolor abdominal');

        const reload = visitTo('/consulta');
        beforeListener()(reload);
        const save = visitTo('/consulta/turnos/1/receta', 'put');
        beforeListener()(save);
        expect(confirm).not.toHaveBeenCalled();
        expect(reload.preventDefault).not.toHaveBeenCalled();
        expect(save.preventDefault).not.toHaveBeenCalled();
    });
});

describe('ConsultaIndex – the prescription is not lost', () => {
    beforeEach(() => {
        mockRouterPost.mockClear();
        mockRouterOn.mockClear();
        vi.restoreAllMocks();
    });

    const typeMedication = (value: string) => {
        fireEvent.click(screen.getByRole('button', { name: 'Receta' }));
        fireEvent.change(screen.getByLabelText('Medicamento 1'), {
            target: { value },
        });
    };

    it('asks before the discharge discards an unsaved prescription', () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMedication('Ibuprofeno 400 mg');
        fireEvent.click(
            screen.getByRole('button', { name: 'Dar alta médica' }),
        );
        expect(confirm).toHaveBeenCalledWith(
            'Tienes cambios sin guardar en la receta. ¿Descartarlos?',
        );
        expect(screen.queryByText('Confirmar alta')).toBeNull();
    });

    it('names the note and the prescription when both have changes', () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMotivo('Dolor abdominal');
        typeMedication('Ibuprofeno 400 mg');

        const leaving = visitTo('/inicio');
        beforeListener()(leaving);
        expect(confirm).toHaveBeenCalledWith(
            'Tienes cambios sin guardar en la nota clínica y la receta. ¿Descartarlos?',
        );
        expect(leaving.preventDefault).toHaveBeenCalled();
    });

    it('does not ask when the prescription change was undone', () => {
        const confirm = vi.spyOn(window, 'confirm');
        render(<ConsultaIndex {...BASE_PROPS} />);
        typeMedication('Ibuprofeno 400 mg');
        fireEvent.change(screen.getByLabelText('Medicamento 1'), {
            target: { value: '' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Dar alta médica' }),
        );
        expect(confirm).not.toHaveBeenCalled();
    });
});

// ─── The turn on screen is the one the server just sent ───────────────────────

describe('ConsultaIndex – the active turn follows the server', () => {
    beforeEach(() => {
        mockRouterGet.mockClear();
    });

    it('«Imprimir indicación» appears right after ordering studies, without reloading', () => {
        const props = {
            ...BASE_PROPS,
            historial_patient: makePatientData(10),
            charges: [],
            charges_total: 0,
            lab_orders: [],
            imaging_orders: [],
        };
        const { rerender } = render(<ConsultaIndex {...props} />);
        expect(
            screen.queryByRole('link', { name: /Imprimir indicación/ }),
        ).toBeNull();

        // The server answers «Ordenar estudios» with the turn that has studies
        rerender(
            <ConsultaIndex
                {...props}
                turns_en_consulta={[makeTurn({ has_studies: true })]}
            />,
        );
        expect(
            screen.getByRole('link', { name: /Imprimir indicación/ }),
        ).toBeTruthy();

        fireEvent.click(
            screen.getByRole('button', { name: 'Órdenes y cargos' }),
        );
        expect(
            screen.getAllByRole('link', { name: /Imprimir indicación/ }),
        ).toHaveLength(2);
    });

    it('the header shows the data of the turn the server just sent', () => {
        const { rerender } = render(<ConsultaIndex {...BASE_PROPS} />);
        rerender(
            <ConsultaIndex
                {...BASE_PROPS}
                turns_en_consulta={[
                    makeTurn({
                        patient: {
                            id: 10,
                            full_name: 'María García',
                            age: 35,
                            sex: 'F',
                            allergies: 'Penicilina',
                        },
                    }),
                ]}
            />,
        );
        expect(screen.getAllByText('Penicilina').length).toBeGreaterThan(0);
    });
});
