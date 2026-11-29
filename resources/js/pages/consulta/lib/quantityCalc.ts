/**
 * Quantity to dispense of a prescription line: units per dose × doses per day
 * × days, rounded up. Only when the line allows it (a countable dose such as
 * «1 cápsula» and a regular frequency such as «cada 8 horas»); otherwise the
 * doctor types it.
 */

const WORDS: Record<string, number> = {
    una: 1,
    un: 1,
    uno: 1,
    dos: 2,
    tres: 3,
    cuatro: 4,
    cinco: 5,
    seis: 6,
    siete: 7,
    ocho: 8,
    nueve: 9,
    diez: 10,
    once: 11,
    doce: 12,
    veinticuatro: 24,
};

/** Abbreviations doctors write for the doses per day */
const ABBREVIATIONS: Record<string, number> = {
    od: 1,
    qd: 1,
    bid: 2,
    tid: 3,
    qid: 4,
};

/**
 * Units measured by volume or weight are not counted as pieces, nor a spoon of
 * syrup or units of insulin: what is dispensed is the bottle or the vial. Only
 * the unit right after the amount counts, joined or not: «500mg», «5 ml» and
 * «1 gramo» are not pieces, «1 tableta de 500 mg» is one tablet.
 */
const NOT_COUNTABLE =
    /^\s*(ml|cc|mg|mcg|g|gr|l|ui|u|gotas?|puffs?|inhalaciones?|gramos?|miligramos?|microgramos?|mililitros?|cucharadas?|cucharaditas?|unidad|unidades)(?![a-z])/;

const normalize = (s: string) =>
    s
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .trim();

/** «1», «1.5», «1/2», «½», «una» → the number and the text after it */
function leadingNumber(text: string): { value: number; rest: string } | null {
    const t = text.replace('½', '1/2').replace('¼', '1/4');
    const fraction = t.match(/^(\d+)\s*\/\s*(\d+)/);
    if (fraction) {
        return {
            value: Number(fraction[1]) / Number(fraction[2]),
            rest: t.slice(fraction[0].length),
        };
    }
    const number = t.match(/^(\d+(?:[.,]\d+)?)/);
    if (number) {
        return {
            value: Number(number[1].replace(',', '.')),
            rest: t.slice(number[0].length),
        };
    }
    const word = t.match(/^([a-z]+)/);

    return word && word[1] in WORDS
        ? { value: WORDS[word[1]], rest: t.slice(word[0].length) }
        : null;
}

/**
 * «cada 8 horas» or «cada ocho horas» → 3, «2 veces al día» or «3 veces
 * diarias» → 2 and 3, «diario» or «todos los días» → 1, «BID» → 2; null if
 * irregular («cada 5 horas», «según necesidad»)
 */
export function dosesPerDay(frequency: string): number | null {
    const f = normalize(frequency);
    if (f === '') return null;

    const abbreviation = ABBREVIATIONS[f.replace(/\./g, '')];
    if (abbreviation !== undefined) return abbreviation;

    const hours = f.match(/(?:cada|c\/)\s*(\S+?)\s*(?:h|hr|hrs|hora|horas)\b/);
    if (hours) {
        const n = leadingNumber(hours[1]);
        return n !== null && n.rest === '' && n.value > 0 && 24 % n.value === 0
            ? 24 / n.value
            : null;
    }
    const times = f.match(/^(\S+)\s+vez|^(\S+)\s+veces/);
    if (times && /(al|por|cada|en el)\s+dia|diari[ao]s?\b/.test(f)) {
        return leadingNumber(times[1] ?? times[2])?.value ?? null;
    }
    if (
        /^(diario|diaria|diariamente|todos los dias|cada dia|cada noche|cada manana|al dia|una vez)$/.test(
            f,
        )
    ) {
        return 1;
    }

    return null;
}

/** «1 cápsula» → 1, «1/2 tableta» → 0.5; null for ml, mg, drops, zero or no number */
export function unitsPerDose(dose: string): number | null {
    const amount = leadingNumber(normalize(dose));
    if (amount === null || NOT_COUNTABLE.test(amount.rest)) return null;

    return Number.isFinite(amount.value) && amount.value > 0
        ? amount.value
        : null;
}

export function computeQuantity(line: {
    dose: string;
    frequency: string;
    duration_days: string;
    is_continuous: boolean;
}): number | null {
    if (line.is_continuous) return null;
    const days = /^\d+$/.test(line.duration_days.trim())
        ? parseInt(line.duration_days, 10)
        : 0;
    const perDose = unitsPerDose(line.dose);
    const perDay = dosesPerDay(line.frequency);
    if (days < 1 || perDose === null || !perDay) return null;

    return Math.ceil(perDose * perDay * days);
}

type QuantityLine = Parameters<typeof computeQuantity>[0];

/**
 * Why the quantity of a line was not computed, so the doctor knows what to
 * write; null when it is computed or nothing is typed yet
 */
export function quantityHint(line: QuantityLine): string | null {
    if (line.dose.trim() === '' && line.frequency.trim() === '') return null;
    if (computeQuantity(line) !== null) return null;
    if (line.is_continuous) return 'Tratamiento continuo: escribe la cantidad.';

    if (line.dose.trim() !== '' && unitsPerDose(line.dose) === null) {
        const amount = leadingNumber(normalize(line.dose));
        return amount !== null && NOT_COUNTABLE.test(amount.rest)
            ? 'Dosis en ml, mg o gotas: escribe la cantidad a despachar.'
            : 'Escribe la dosis con número, p. ej. «1 cápsula».';
    }
    if (line.frequency.trim() !== '' && !dosesPerDay(line.frequency)) {
        return 'Frecuencia no reconocida; usa p. ej. «cada 8 horas» o «2 veces al día».';
    }

    return line.duration_days.trim() === '' ? 'Faltan los días.' : null;
}
