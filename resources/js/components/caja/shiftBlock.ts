import type { CashShiftProp } from '@/types/global';

/**
 * Why the open shift does not let this user collect, or null when it does:
 * it belongs to another cashier, or it was left open from a previous day
 * (the cash day ends at 7:00) and has to be counted and closed first.
 */
export function collectBlockedReason(
    shift: CashShiftProp | null,
): string | null {
    if (shift === null || shift.can_collect) return null;
    // «05/12/2026 6:59 AM» → «el 05/12/2026 a las 6:59 AM»: with the hour, a
    // shift opened today before 7:00 is not taken for today's
    const [day, ...time] = shift.opened_at.split(' ');
    const when = `el ${day} a las ${time.join(' ')}`;
    if (shift.pending_close && shift.can_operate) {
        return `El turno de caja abierto ${when} no se cerró. Cuádralo y ciérralo, y abre el turno de hoy para cobrar.`;
    }
    if (shift.pending_close) {
        return `El turno de caja abierto ${when} por ${shift.opened_by} no se cerró. Debe cuadrarlo y cerrarlo esa persona o un administrador.`;
    }
    return `La caja está abierta por ${shift.opened_by}. Solo esa persona puede cobrar en este turno.`;
}
