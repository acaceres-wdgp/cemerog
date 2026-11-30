/**
 * Quantity to dispense of a prescription line, computed from the dose, the
 * frequency and the days when they allow it.
 */
import { describe, expect, it } from 'vitest';
import {
    computeQuantity,
    dosesPerDay,
    quantityHint,
    unitsPerDose,
} from '@/pages/consulta/lib/quantityCalc';

describe('doses per day from the frequency', () => {
    it.each([
        ['cada 8 horas', 3],
        ['Cada 12 horas', 2],
        ['c/6 h', 4],
        ['cada 6h', 4],
        ['cada 24 horas', 1],
        ['3 veces al día', 3],
        ['dos veces al dia', 2],
        ['una vez al día', 1],
        ['1 vez por día', 1],
        ['diario', 1],
        ['cada día', 1],
        ['cada noche', 1],
        ['en la mañana', null],
        ['si hay dolor', null],
        ['cada 5 horas', null],
        ['', null],
        // Written in words, without «al día», and the usual abbreviations
        ['cada ocho horas', 3],
        ['cada doce horas', 2],
        ['cada veinticuatro horas', 1],
        ['3 veces diarias', 3],
        ['2 veces en el día', 2],
        ['tres veces por día', 3],
        ['diariamente', 1],
        ['todos los días', 1],
        ['una vez diaria', 1],
        ['cada 24 h', 1],
        ['BID', 2],
        ['tid', 3],
        ['QID', 4],
        ['OD', 1],
        ['qd', 1],
        ['según necesidad', null],
        ['cada 8 horas si hay fiebre', 3],
    ])('«%s» → %s', (frequency, expected) => {
        expect(dosesPerDay(frequency)).toBe(expected);
    });
});

describe('units per dose', () => {
    it.each([
        ['1 cápsula', 1],
        ['2 tabletas', 2],
        ['1/2 tableta', 0.5],
        ['½ tableta', 0.5],
        ['1.5 tabletas', 1.5],
        ['1 sobre', 1],
        ['1 ampolla', 1],
        ['una tableta', 1],
        ['5 ml', null],
        ['500 mg', null],
        ['10 gotas', null],
        ['aplicar', null],
        ['1 g', null],
        ['2 puffs', null],
        ['1 supositorio', 1],
        ['1 óvulo', 1],
        // The full name of a unit of volume or weight is not a piece either
        ['1 gramo', null],
        ['2 gramos', null],
        ['500 miligramos', null],
        ['100 microgramos', null],
        ['5 mililitros', null],
        ['1 cucharada', null],
        ['2 cucharaditas', null],
        ['10 unidades', null],
        ['1 unidad', null],
        ['2tabletas', 2],
        ['1 tableta de 500 mg', 1],
        ['1 tableta (500mg)', 1],
    ])('«%s» → %s', (dose, expected) => {
        expect(unitsPerDose(dose)).toBe(expected);
    });

    it.each(['5ml', '500mg', '1g', '10gotas', '2puffs', '2.5ml', '5ML', '1u'])(
        '«%s» with the unit next to the number is not countable',
        (dose) => {
            expect(unitsPerDose(dose)).toBeNull();
        },
    );

    it.each(['1/0 tableta', '0 tabletas', '0/2 tableta'])(
        '«%s» is not a valid amount',
        (dose) => {
            expect(unitsPerDose(dose)).toBeNull();
        },
    );
});

describe('quantity to dispense', () => {
    const line = (
        dose: string,
        frequency: string,
        duration_days: string,
        is_continuous = false,
    ) => ({ dose, frequency, duration_days, is_continuous });

    it('is dose × doses per day × days, rounded up', () => {
        expect(computeQuantity(line('1 cápsula', 'cada 8 horas', '7'))).toBe(
            21,
        );
        expect(computeQuantity(line('1/2 tableta', 'cada 12 horas', '5'))).toBe(
            5,
        );
        expect(computeQuantity(line('1/2 tableta', 'cada 8 horas', '5'))).toBe(
            8,
        );
    });

    it('is not computed without days, when continuous, or with ml and «si hay dolor»', () => {
        expect(
            computeQuantity(line('1 cápsula', 'cada 8 horas', '')),
        ).toBeNull();
        expect(
            computeQuantity(line('1 tableta', 'diario', '30', true)),
        ).toBeNull();
        expect(computeQuantity(line('5 ml', 'cada 8 horas', '7'))).toBeNull();
        expect(
            computeQuantity(line('1 tableta', 'si hay dolor', '3')),
        ).toBeNull();
    });

    it('is not computed from a dose in mg or ml written next to the number', () => {
        expect(computeQuantity(line('500mg', 'cada 8 horas', '7'))).toBeNull();
        expect(computeQuantity(line('5ml', 'cada 8 horas', '7'))).toBeNull();
    });

    it('counts the tablets when the strength comes after them', () => {
        expect(
            computeQuantity(line('1 tableta de 500 mg', 'cada 8 horas', '7')),
        ).toBe(21);
    });

    it('is not computed when there would be nothing to dispense', () => {
        expect(
            computeQuantity(line('1 tableta', '0 veces al día', '7')),
        ).toBeNull();
        expect(
            computeQuantity(line('1/0 tableta', 'cada 8 horas', '7')),
        ).toBeNull();
    });
});

describe('why the quantity is not computed', () => {
    const line = (
        dose: string,
        frequency: string,
        duration_days: string,
        is_continuous = false,
    ) => ({ dose, frequency, duration_days, is_continuous });

    it.each([
        [
            line('5 ml', 'cada 8 horas', '7'),
            'Dosis en ml, mg o gotas: escribe la cantidad a despachar.',
        ],
        [
            line('1 cucharada', 'cada 8 horas', '7'),
            'Dosis en ml, mg o gotas: escribe la cantidad a despachar.',
        ],
        [
            line('aplicar', 'cada 8 horas', '7'),
            'Escribe la dosis con número, p. ej. «1 cápsula».',
        ],
        [
            line('1 tableta', 'si hay dolor', '3'),
            'Frecuencia no reconocida; usa p. ej. «cada 8 horas» o «2 veces al día».',
        ],
        [line('1 tableta', 'cada 8 horas', ''), 'Faltan los días.'],
        [
            line('1 tableta', 'diario', '', true),
            'Tratamiento continuo: escribe la cantidad.',
        ],
    ])('%o → %s', (row, expected) => {
        expect(quantityHint(row)).toBe(expected);
    });

    it('says nothing when it is computed or nothing is typed yet', () => {
        expect(quantityHint(line('1 tableta', 'cada 8 horas', '7'))).toBeNull();
        expect(quantityHint(line('', '', ''))).toBeNull();
    });
});
