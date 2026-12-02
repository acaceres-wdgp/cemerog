/**
 * Consulta › «Imprimir indicación»: the studies ordered in the consultation,
 * without prices, so the patient can do them elsewhere.
 */
import React from 'react';
import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: () => null,
    router: { post: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
}));

import ConsultaActions from '@/pages/consulta/components/ConsultaActions';
import CuentaOrdenesTab from '@/pages/consulta/components/CuentaOrdenesTab';
import IndicacionImprimir from '@/pages/consulta/indicacion-imprimir';
import type { TurnItem } from '@/pages/consulta/types';

const turn = {
    id: 12,
    turn_number: 3,
    status: 'en_consulta',
    patient: {
        id: 9,
        full_name: 'Rosa María Peña',
        age: 34,
        sex: 'F',
        allergies: null,
    },
    doctor: { id: 1, full_name: 'Dr. Demo', specialty: 'Medicina General' },
} as unknown as TurnItem;

describe('Imprimir indicación de estudios', () => {
    it('appears once the doctor has ordered studies', () => {
        const { rerender } = render(
            <ConsultaActions
                activeTab="nota"
                setActiveTab={vi.fn()}
                turn={{ ...turn, has_studies: false }}
                turnsEnEspera={[]}
            />,
        );
        expect(
            screen.queryByRole('link', { name: /Imprimir indicación/ }),
        ).toBeNull();

        rerender(
            <ConsultaActions
                activeTab="nota"
                setActiveTab={vi.fn()}
                turn={{ ...turn, has_studies: true }}
                turnsEnEspera={[]}
            />,
        );
        const link = screen.getByRole('link', { name: /Imprimir indicación/ });
        expect(link).toHaveAttribute(
            'href',
            '/consulta/turnos/12/estudios/imprimir',
        );
        expect(link).toHaveAttribute('target', '_blank');
    });

    it('also from «Órdenes y cargos»', () => {
        render(
            <CuentaOrdenesTab
                charges={[]}
                chargesTotal={0}
                printUrl="/consulta/turnos/12/estudios/imprimir"
            />,
        );

        expect(
            screen.getByRole('link', { name: /Imprimir indicación/ }),
        ).toHaveAttribute('href', '/consulta/turnos/12/estudios/imprimir');
    });

    it('prints the studies, the indication, the preparation and the doctor, without prices', () => {
        render(
            <IndicacionImprimir
                clinic={
                    {
                        name: 'Clínica',
                        rnc: '',
                        phone: '',
                        address: '',
                    } as never
                }
                indication={{
                    date: '02/12/2026',
                    turn_number: 3,
                    patient: {
                        full_name: 'Rosa María Peña',
                        age: 34,
                        sex: 'F',
                        document_number: '001-0000000-1',
                    },
                    doctor: {
                        name: 'Dr. Franklin Rodríguez',
                        exequatur: '123-45',
                        specialty: 'Medicina Interna',
                    },
                    lab: ['Glucosa en ayunas', 'Hemograma completo'],
                    imaging: ['Sonografía abdominal'],
                    clinical_indication: 'Dolor en hipocondrio derecho.',
                    preparations: ['Ayuno de 8 horas.'],
                }}
            />,
        );

        const text = document.body.textContent ?? '';
        expect(text).toContain('Indicación de estudios');
        expect(text).toContain('Glucosa en ayunas');
        expect(text).toContain('Sonografía abdominal');
        expect(text).toContain('Dolor en hipocondrio derecho.');
        expect(text).toContain('Ayuno de 8 horas.');
        expect(text).toContain('Exequatur: 123-45');
        expect(text).toContain('en el centro de su preferencia');
        expect(text).not.toContain('RD$');
    });
});
