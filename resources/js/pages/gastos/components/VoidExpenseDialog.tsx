import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import ConfirmDialog from '@/components/cemerog/ConfirmDialog';
import FormField from '@/components/cemerog/FormField';
import { formatMoney } from '@/lib/money';
import type { ExpenseRow } from '../types';

/**
 * Anular un gasto, con su motivo. It stays in the list, marked, and stops
 * counting; cash goes back to its shift while that shift is open.
 */
export default function VoidExpenseDialog({
    expense,
    onClose,
}: {
    expense: ExpenseRow;
    onClose: () => void;
}) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const [reason, setReason] = useState('');
    const [isLoading, setIsLoading] = useState(false);

    const confirm = () => {
        setIsLoading(true);
        router.post(
            `/gastos/${expense.id}/anular`,
            { reason: reason.trim() },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onFinish: () => setIsLoading(false),
            },
        );
    };

    return (
        <ConfirmDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title="Anular gasto"
            description={`${expense.description} · ${formatMoney(expense.amount)}. Seguirá en la lista, marcado, y no se sumará.${
                expense.payment_method === 'efectivo'
                    ? ' El efectivo vuelve al turno de caja.'
                    : ''
            }`}
            confirmLabel="Anular gasto"
            variant="destructive"
            onConfirm={confirm}
            isLoading={isLoading}
            confirmDisabled={reason.trim() === ''}
        >
            <FormField
                as="textarea"
                name="reason"
                label="Motivo"
                rows={2}
                maxLength={255}
                value={reason}
                error={errors.reason ?? errors.expense}
                onChange={(e) => setReason(e.target.value)}
                required
            />
        </ConfirmDialog>
    );
}
