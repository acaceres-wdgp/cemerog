/**
 * Emergencia › detail: vital signs, medications and supplies.
 */
import React from 'react';
import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { mockPost, mockPut, mockPatch, mockPoll, mockToast } = vi.hoisted(
    () => ({
        mockPost: vi.fn(),
        mockPut: vi.fn(),
        mockPatch: vi.fn(),
        mockPoll: vi.fn(),
        mockToast: vi.fn(),
    }),
);

vi.mock('sonner', async (importOriginal) => ({
    ...(await importOriginal<typeof import('sonner')>()),
    toast: Object.assign(vi.fn(), {
        info: mockToast,
        success: vi.fn(),
        error: vi.fn(),
    }),
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: {
        post: mockPost,
        put: mockPut,
        patch: mockPatch,
        get: vi.fn(),
        visit: vi.fn(),
    },
    usePage: () => ({
        props: { errors: {}, auth: { user: { name: 'Lic. Rosa' } } },
    }),
    usePoll: mockPoll,
}));

import EmergenciaShow from '@/pages/emergencia/show';
import type { EmergencyDetail } from '@/pages/emergencia/types';

const emergency: EmergencyDetail = {
    id: 4,
    number: 'E-000004',
    status: 'activa',
    arrived_at: new Date().toISOString(),
    arrived_time: '09:05',
    arrived_on: '31/10/2026 09:05',
    reason: 'Dificultad respiratoria',
    doctor: 'Dr. Franklin Rodríguez',
    last_vital: null,
    last_vital_time: null,
    cubicle: { id: 2, name: 'Cub. 2' },
    patient: {
        id: 9,
        full_name: 'José Tavárez',
        sex: 'M',
        age: null,
        document_number: null,
        profile_incomplete: true,
        document_type: 'no_tiene',
        birth_date: null,
        phone: null,
        allergies: null,
        blood_type: null,
        emergency_contact_name: null,
        expediente_number: 'P-00009',
    },
    account: { id: 1, total: 150000, charges_count: 1 },
    from_consulta: false,
};

const catalog = [
    {
        id: 1,
        code: 'MED-001',
        name: 'Dipirona 1 g/2 ml',
        presentation: 'Ampolla',
        kind: 'medicamento' as const,
        price: 15000,
        stock: 10,
    },
    {
        id: 3,
        code: 'MED-002',
        name: 'Ranitidina 50 mg',
        presentation: 'Ampolla',
        kind: 'medicamento' as const,
        price: 12000,
        stock: 5,
    },
    {
        id: 2,
        code: 'INS-001',
        name: 'Gasa estéril 4x4',
        presentation: null,
        kind: 'insumo' as const,
        price: 2500,
        stock: 40,
    },
];

const renderShow = (overrides = {}) =>
    render(
        <EmergenciaShow
            emergency={emergency}
            vitals={[]}
            applications={[]}
            catalog={catalog}
            routes={['IV', 'IM', 'VO']}
            can_discharge={false}
            free_cubicles={[{ id: 3, name: 'Cub. 3' }]}
            {...overrides}
        />,
    );

describe('Detalle de Emergencia', () => {
    beforeEach(() => mockPost.mockClear());

    const instructions = [
        {
            id: 2,
            text: 'Repetir troponina en 3 horas.',
            author: 'Dra. Patricia Inoa',
            at: '31/10/2026 10:30 AM',
            source: 'emergencia' as const,
        },
        {
            id: 1,
            text: 'Canalizar vía periférica.\nEKG y troponina.',
            author: 'Dr. Franklin Rodríguez',
            at: '31/10/2026 9:05 AM',
            source: 'consulta' as const,
        },
    ];

    it("lists the doctor's instructions between the patient and the exit", () => {
        renderShow({ instructions });

        const card = screen.getByRole('region', {
            name: 'Instrucciones del doctor',
        });
        const items = within(card).getAllByRole('listitem');
        expect(items).toHaveLength(2);
        expect(items[0].textContent).toContain('Repetir troponina en 3 horas.');
        expect(items[0].textContent).toContain('Dra. Patricia Inoa');
        expect(items[1].textContent).toContain('EKG y troponina.');
        expect(items[1].textContent).toContain('al pasar desde Consulta');
        // A nurse sees them but cannot add
        expect(
            within(card).queryByRole('button', { name: /Agregar/ }),
        ).toBeNull();

        const titles = screen
            .getAllByRole('heading', { level: 2 })
            .map((h) => h.textContent);
        const at = (t: string) => titles.findIndex((x) => x?.includes(t));
        expect(at('Datos del paciente')).toBeLessThan(
            at('Instrucciones del doctor'),
        );
        expect(at('Instrucciones del doctor')).toBeLessThan(
            at('Salida del paciente'),
        );
    });

    it('reloads only the instructions and the studies every 15 seconds while the emergency is active', () => {
        mockPoll.mockClear();
        renderShow();
        expect(mockPoll).toHaveBeenCalledWith(
            15000,
            { only: ['instructions', 'lab_orders', 'imaging_orders'] },
            { autoStart: true },
        );

        cleanup();
        mockPoll.mockClear();
        renderShow({ emergency: { ...emergency, status: 'alta' } });
        expect(mockPoll).toHaveBeenCalledWith(
            15000,
            { only: ['instructions', 'lab_orders', 'imaging_orders'] },
            { autoStart: false },
        );
    });

    it('marks the instructions that arrive while the screen is open', () => {
        mockToast.mockClear();
        const { rerender } = render(
            <EmergenciaShow
                emergency={emergency}
                vitals={[]}
                applications={[]}
                catalog={catalog}
                routes={['IV']}
                can_discharge={false}
                free_cubicles={[]}
                instructions={[instructions[1]]}
            />,
        );
        expect(screen.queryByText('Nueva')).toBeNull();

        rerender(
            <EmergenciaShow
                emergency={emergency}
                vitals={[]}
                applications={[]}
                catalog={catalog}
                routes={['IV']}
                can_discharge={false}
                free_cubicles={[]}
                instructions={instructions}
            />,
        );

        const item = screen
            .getByText('Repetir troponina en 3 horas.')
            .closest('li')!;
        expect(within(item).getByText('Nueva')).toBeTruthy();
        expect(mockToast).toHaveBeenCalledWith(
            'Nueva instrucción de Dra. Patricia Inoa',
        );
    });

    it('a doctor adds an instruction from the card', () => {
        renderShow({ instructions, can_add_instructions: true });

        const card = screen.getByRole('region', {
            name: 'Instrucciones del doctor',
        });
        fireEvent.click(
            within(card).getByRole('button', { name: 'Agregar instrucción' }),
        );
        const dialog = screen.getByRole('dialog', {
            name: 'Agregar instrucción',
        });
        const submit = within(dialog).getByRole('button', {
            name: 'Agregar instrucción',
        });
        expect(submit).toBeDisabled();
        fireEvent.change(within(dialog).getByLabelText(/Instrucción/), {
            target: { value: 'Si la presión baja de 90/60, avisarme.' },
        });
        fireEvent.click(submit);

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/instrucciones',
            { text: 'Si la presión baja de 90/60, avisarme.' },
            expect.anything(),
        );
    });

    it('says when there are no instructions', () => {
        renderShow();
        expect(
            screen.getByText('Aún no hay instrucciones del médico.'),
        ).toBeTruthy();

        cleanup();
        renderShow({ emergency: { ...emergency, from_consulta: true } });
        expect(screen.getByText(/no dejó instrucciones/)).toBeTruthy();
    });

    it('records a vital-sign reading', () => {
        renderShow();

        fireEvent.click(screen.getByRole('button', { name: /Registrar toma/ }));
        const save = screen.getByRole('button', { name: /Guardar toma/ });
        expect(save).toBeDisabled();
        for (const [label, value] of [
            ['Presión arterial', '145/90'],
            ['Frec. cardíaca', '98'],
            ['Frec. resp.', '22'],
            ['Temperatura', '38.4'],
            ['SpO₂', '93'],
        ]) {
            fireEvent.change(screen.getByLabelText(label), {
                target: { value },
            });
        }
        fireEvent.click(save);

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/signos-vitales',
            {
                presion_arterial: '145/90',
                frecuencia_cardiaca: 98,
                frecuencia_respiratoria: 22,
                temp: 38.4,
                saturacion_o2: 93,
                glucemia: null,
            },
            expect.anything(),
        );
    });

    it('lists the readings with the latest values', () => {
        renderShow({
            vitals: [
                {
                    id: 2,
                    time: '09:40',
                    presion_arterial: '130/85',
                    frecuencia_cardiaca: 90,
                    frecuencia_respiratoria: 20,
                    temp: 37.9,
                    saturacion_o2: 95,
                    glucemia: null,
                    taken_by: 'Lic. Yaniris Cabrera',
                },
                {
                    id: 1,
                    time: '09:10',
                    presion_arterial: '145/90',
                    frecuencia_cardiaca: 98,
                    frecuencia_respiratoria: 22,
                    temp: 38.4,
                    saturacion_o2: 93,
                    glucemia: 110,
                    taken_by: 'Lic. Yaniris Cabrera',
                },
            ],
        });

        expect(screen.getByText('2 tomas · última 09:40')).toBeTruthy();
        expect(screen.getAllByText('Lic. Yaniris Cabrera')).toHaveLength(2);
    });

    it('applies a medication from the catalog with its route and charge', () => {
        renderShow();

        fireEvent.click(screen.getByRole('button', { name: 'Aplicar' }));
        const dialog = screen.getByRole('dialog');
        expect(within(dialog).queryByText('Gasa estéril 4x4')).toBeNull();
        fireEvent.click(
            within(dialog).getByRole('checkbox', { name: /Dipirona/ }),
        );
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'Más: Dipirona 1 g/2 ml',
            }),
        );
        expect(within(dialog).getByText('RD$300.00')).toBeTruthy();
        fireEvent.change(
            within(dialog).getByLabelText('Vía de Dipirona 1 g/2 ml'),
            { target: { value: 'IM' } },
        );
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'Registrar aplicación',
            }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/aplicaciones',
            {
                kind: 'medicamento',
                items: [{ inventory_item_id: 1, quantity: 2, route: 'IM' }],
            },
            expect.anything(),
        );
    });

    it('applies several medications at once, each with its quantity and route', () => {
        renderShow();

        fireEvent.click(screen.getByRole('button', { name: 'Aplicar' }));
        const dialog = screen.getByRole('dialog');
        fireEvent.click(
            within(dialog).getByRole('checkbox', { name: /Dipirona/ }),
        );
        // The search narrows the list; what is selected stays
        fireEvent.change(within(dialog).getByLabelText('Buscar en almacén'), {
            target: { value: 'rani' },
        });
        expect(
            within(dialog).queryByRole('checkbox', { name: /Dipirona/ }),
        ).toBeNull();
        fireEvent.click(
            within(dialog).getByRole('checkbox', { name: /Ranitidina/ }),
        );
        fireEvent.change(
            within(dialog).getByLabelText('Vía de Ranitidina 50 mg'),
            { target: { value: 'VO' } },
        );
        expect(
            within(dialog).getByText('2 medicamentos seleccionados'),
        ).toBeTruthy();
        expect(within(dialog).getByText('RD$270.00')).toBeTruthy();

        // Removing one from the selection
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'Quitar Dipirona 1 g/2 ml',
            }),
        );
        expect(
            within(dialog).getByText('1 medicamento seleccionado'),
        ).toBeTruthy();
        fireEvent.click(
            within(dialog).getByRole('checkbox', { name: /Ranitidina/ }),
        );
        expect(
            within(dialog).getByRole('button', {
                name: 'Registrar aplicación',
            }),
        ).toHaveProperty('disabled', true);

        fireEvent.change(within(dialog).getByLabelText('Buscar en almacén'), {
            target: { value: '' },
        });
        fireEvent.click(
            within(dialog).getByRole('checkbox', { name: /Dipirona/ }),
        );
        fireEvent.click(
            within(dialog).getByRole('checkbox', { name: /Ranitidina/ }),
        );
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'Registrar 2 aplicaciones',
            }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/aplicaciones',
            {
                kind: 'medicamento',
                items: [
                    { inventory_item_id: 1, quantity: 1, route: 'IV' },
                    { inventory_item_id: 3, quantity: 1, route: 'IV' },
                ],
            },
            expect.anything(),
        );
    });

    it('a medication brought by the patient is recorded without charge', () => {
        renderShow();

        fireEvent.click(screen.getByRole('button', { name: 'Aplicar' }));
        const dialog = screen.getByRole('dialog');
        fireEvent.click(within(dialog).getByLabelText(/Lo trajo el paciente/));
        fireEvent.change(within(dialog).getByLabelText(/Medicamento/), {
            target: { value: 'Salbutamol propio' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', {
                name: 'Registrar aplicación',
            }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/aplicaciones',
            {
                kind: 'medicamento',
                quantity: 1,
                route: 'IV',
                brought_by_patient: true,
                description: 'Salbutamol propio',
            },
            expect.anything(),
        );
    });

    it('registers a supply', () => {
        renderShow({
            applications: [
                {
                    id: 1,
                    kind: 'medicamento',
                    time: '09:12',
                    description: 'Dipirona 1 g/2 ml',
                    quantity: 1,
                    route: 'IV',
                    total: 15000,
                    brought_by_patient: false,
                    stock_left: 9,
                    applied_by: 'Lic. Yaniris Cabrera',
                    voided: false,
                    void_reason: null,
                    voided_by: null,
                    can_edit: false,
                },
            ],
        });
        expect(screen.getByText('−1 · quedan 9')).toBeTruthy();

        fireEvent.click(
            screen.getByRole('button', { name: 'Registrar insumo' }),
        );
        const dialog = screen.getByRole('dialog');
        expect(within(dialog).queryByLabelText(/Vía/)).toBeNull();
        fireEvent.click(within(dialog).getByRole('checkbox', { name: /Gasa/ }));
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Registrar insumo' }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/aplicaciones',
            {
                kind: 'insumo',
                items: [{ inventory_item_id: 2, quantity: 1 }],
            },
            expect.anything(),
        );
    });

    const applied = (overrides = {}) => ({
        id: 7,
        kind: 'medicamento' as const,
        time: '09:12',
        description: 'Dipirona 1 g/2 ml',
        quantity: 2,
        route: 'IV',
        total: 30000,
        brought_by_patient: false,
        stock_left: 8,
        applied_by: 'Lic. Yaniris Cabrera',
        voided: false,
        void_reason: null,
        voided_by: null,
        can_edit: true,
        ...overrides,
    });

    it('corrects the quantity and route of an applied medication', () => {
        mockPut.mockClear();
        renderShow({ applications: [applied()] });

        fireEvent.click(
            screen.getByRole('button', { name: 'Corregir Dipirona 1 g/2 ml' }),
        );
        const dialog = screen.getByRole('dialog');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Más' }));
        fireEvent.change(within(dialog).getByLabelText(/Vía/), {
            target: { value: 'IM' },
        });
        expect(within(dialog).getByText(/RD\$450\.00/)).toBeTruthy();
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Guardar corrección' }),
        );

        expect(mockPut).toHaveBeenCalledWith(
            '/emergencia/4/aplicaciones/7',
            { quantity: 3, route: 'IM' },
            expect.anything(),
        );
    });

    it('voids an applied medication with its reason', () => {
        renderShow({ applications: [applied()] });

        fireEvent.click(
            screen.getByRole('button', { name: 'Anular Dipirona 1 g/2 ml' }),
        );
        const dialog = screen.getByRole('dialog');
        const confirm = within(dialog).getByRole('button', { name: 'Anular' });
        expect(confirm).toHaveProperty('disabled', true);
        fireEvent.change(within(dialog).getByLabelText(/Motivo/), {
            target: { value: 'Paciente equivocado' },
        });
        fireEvent.click(confirm);

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/aplicaciones/7/anular',
            { reason: 'Paciente equivocado' },
            expect.anything(),
        );
    });

    it('a voided one stays listed, marked with its reason and without actions', () => {
        renderShow({
            applications: [
                applied({
                    voided: true,
                    void_reason: 'Paciente equivocado',
                    voided_by: 'Lic. Rosa',
                    can_edit: false,
                }),
            ],
        });

        expect(screen.getByText('Anulado')).toBeTruthy();
        expect(
            screen.getByText('Paciente equivocado · Lic. Rosa'),
        ).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: /Corregir Dipirona/ }),
        ).toBeNull();
        expect(
            screen.queryByRole('button', { name: /Anular Dipirona/ }),
        ).toBeNull();
    });

    it('procedures are not enabled yet; analyses and imaging are ordered and listed', () => {
        renderShow({
            lab_catalog: [
                {
                    id: 1,
                    code: '104',
                    name: 'Hemograma completo',
                    category: 'Hematología',
                    price: 30000,
                    preparation: 'No requiere ayuno.',
                },
                {
                    id: 2,
                    code: '130',
                    name: 'Glucosa en ayunas',
                    category: 'Química',
                    price: 25000,
                    preparation: 'Ayuno de 8 horas.',
                },
            ],
            imaging_catalog: [
                {
                    id: 5,
                    code: 'I-01',
                    name: 'Radiografía de tórax PA',
                    modality: 'Radiografía',
                    price: 80000,
                    preparation: 'Retirar objetos metálicos del tórax.',
                },
            ],
            lab_orders: [
                {
                    id: 7,
                    number: 'L-0007',
                    status: 'ordenada',
                    ordered_at: '31/10/2026 09:10',
                    ordered_time: '09:10',
                    tests: ['PCR'],
                    total: 20000,
                    indication: null,
                    cancel_reason: null,
                },
            ],
        });

        expect(
            screen.getByRole('button', { name: /Agregar procedimiento/ }),
        ).toBeDisabled();
        expect(screen.getByText('L-0007 · 09:10')).toBeTruthy();
        expect(screen.getByText('Indicada')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Ordenar' }));
        const dialog = screen.getByRole('dialog');
        // Laboratorio first; imaging in its own tab
        expect(within(dialog).queryByText('Imágenes · Radiografía')).toBeNull();
        fireEvent.click(
            within(dialog).getByRole('checkbox', { name: /Hemograma/ }),
        );
        fireEvent.click(
            within(dialog).getByRole('checkbox', { name: /Glucosa/ }),
        );
        fireEvent.click(within(dialog).getByRole('tab', { name: /Imágenes/ }));
        expect(within(dialog).getByText('Imágenes · Radiografía')).toBeTruthy();
        fireEvent.click(
            within(dialog).getByRole('checkbox', {
                name: /Radiografía de tórax/,
            }),
        );
        expect(
            within(dialog).getByRole('tab', { name: /Laboratorio/ })
                .textContent,
        ).toContain('2');
        expect(
            within(dialog).getByRole('tab', { name: /Imágenes/ }).textContent,
        ).toContain('1');
        expect(within(dialog).getByText('RD$1,350.00')).toBeTruthy();
        expect(within(dialog).getByText(/Ayuno de 8 horas/)).toBeTruthy();
        expect(
            within(dialog).getByText(/Retirar objetos metálicos/),
        ).toBeTruthy();
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Enviar órdenes' }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/estudios',
            { lab_test_ids: [1, 2], imaging_study_ids: [5], indication: null },
            expect.anything(),
        );
    });

    it('an order not started can be cancelled with a reason', () => {
        renderShow({
            lab_orders: [
                {
                    id: 7,
                    number: 'L-0007',
                    status: 'ordenada',
                    ordered_at: '31/10/2026 09:10',
                    ordered_time: '09:10',
                    tests: ['PCR'],
                    total: 20000,
                    indication: null,
                    cancel_reason: null,
                },
            ],
        });

        fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
        const dialog = screen.getByRole('dialog');
        fireEvent.change(within(dialog).getByLabelText(/Motivo/), {
            target: { value: 'Otro laboratorio' },
        });
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Cancelar orden' }),
        );
        expect(mockPost).toHaveBeenCalledWith(
            '/laboratorio/ordenes/7/cancelar',
            { reason: 'Otro laboratorio' },
            expect.anything(),
        );
    });

    it('only internar and cirugía are disabled; without permission the discharge is too', () => {
        renderShow();

        expect(screen.getByRole('button', { name: /Internar/ })).toBeDisabled();
        expect(
            screen.getByRole('button', { name: /Ingreso para cirugía/ }),
        ).toBeDisabled();
        expect(screen.getByRole('button', { name: /Dar alta/ })).toBeDisabled();
        expect(
            screen.getByText('Tu usuario no puede dar el alta'),
        ).toBeTruthy();
    });

    it('the doctor discharges with the same dialog as Consulta', () => {
        renderShow({ can_discharge: true });

        fireEvent.click(screen.getByRole('button', { name: /Dar alta/ }));
        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getByText('Alta médica')).toBeTruthy();
        fireEvent.change(
            within(dialog).getByLabelText('Diagnóstico de egreso'),
            {
                target: { value: 'Crisis asmática resuelta' },
            },
        );
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Confirmar alta' }),
        );

        expect(mockPost).toHaveBeenCalledWith(
            '/emergencia/4/alta',
            {
                type: 'recuperado',
                destination: null,
                reason: null,
                discharge_diagnosis: 'Crisis asmática resuelta',
            },
            expect.anything(),
        );
    });

    it('moves the patient to a free cubicle', () => {
        renderShow();

        fireEvent.click(
            screen.getByRole('button', { name: 'Cambiar cubículo' }),
        );
        const dialog = screen.getByRole('dialog');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Mover' }));
        expect(mockPatch).toHaveBeenCalledWith(
            '/emergencia/4/cubiculo',
            { cubicle_id: 3 },
            expect.anything(),
        );
    });
});
