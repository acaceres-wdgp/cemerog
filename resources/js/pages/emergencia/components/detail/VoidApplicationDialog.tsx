import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import ConfirmDialog from '@/components/cemerog/ConfirmDialog';
import FormField from '@/components/cemerog/FormField';
import emergenciaRoutes from '@/routes/emergencia';
import type { Application } from '../../types';

/**
 * Anular an applied medication or supply, with its reason. It stays listed,
 * marked; from the warehouse it goes back and its charge is removed.
 */
export default function VoidApplicationDialog({
    emergencyId,
    application,
    onClose,
}: {
    emergencyId: number;
    application: Application;
    onClose: () => void;
}) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const [reason, setReason] = useState('');
    const [isLoading, setIsLoading] = useState(false);

    const confirm = () => {
        setIsLoading(true);
        router.post(
            emergenciaRoutes.applications.void.url({
                emergency: emergencyId,
                application: application.id,
            }),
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
            title={`Anular ${application.description}`}
            description={
                application.brought_by_patient
                    ? 'Seguirá en la lista, marcado como anulado.'
                    : `Vuelven ${application.quantity} al almacén y se quita el cargo de la cuenta. Seguirá en la lista, marcado como anulado.`
            }
            confirmLabel="Anular"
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
                error={errors.reason ?? errors.application}
                onChange={(e) => setReason(e.target.value)}
                required
            />
        </ConfirmDialog>
    );
}
