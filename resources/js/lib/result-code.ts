/**
 * Results portal input, formatted as the patient types (as in the design):
 * the code as CMG-XXXX-XXXX.
 */

/** Uppercase letters and digits only */
export const normalizeCode = (value: string) =>
    value.toUpperCase().replace(/[^A-Z0-9]/g, '');

/** «cmg7k4p29xq» → «CMG-7K4P-29XQ»; the CMG prefix is optional */
export function formatCode(value: string): string {
    let code = normalizeCode(value);
    if (code.startsWith('CMG')) code = code.slice(3);
    code = code.slice(0, 8);
    if (code === '') return '';

    return `CMG-${code.slice(0, 4)}${code.length > 4 ? `-${code.slice(4)}` : ''}`;
}

/** The 8 characters of the code */
export const isComplete = (code: string) =>
    normalizeCode(code).replace(/^CMG/, '').length === 8;
