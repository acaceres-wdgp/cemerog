import React, { FormEvent, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import FormDialog from '@/components/cemerog/FormDialog';
import FormField from '@/components/cemerog/FormField';
import { formatMoney } from '@/lib/money';
import emergenciaRoutes from '@/routes/emergencia';
import type { Application } from '../../types';

/** Corregir the quantity and route of an applied medication or supply */
export default function EditApplicationDialog({
    emergencyId,
    application,
    routes,
    onClose,
}: {
    emergencyId: number;
    application: Application;
    routes: string[];
    onClose: () => void;
}) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const isMed = application.kind === 'medicamento';
    const [quantity, setQuantity] = useState(application.quantity);
    const [route, setRoute] = useState(application.route ?? routes[0] ?? '');
    const [isLoading, setIsLoading] = useState(false);
    const unitPrice = application.total / application.quantity;
    const diff = quantity - application.quantity;

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        setIsLoading(true);
        router.put(
            emergenciaRoutes.applications.update.url({
                emergency: emergencyId,
                application: application.id,
            }),
            { quantity, ...(isMed ? { route } : {}) },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onFinish: () => setIsLoading(false),
            },
        );
    };

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={`Corregir ${application.description}`}
            description="El almacén y el cargo a la cuenta se ajustan a la nueva cantidad."
            submitLabel="Guardar corrección"
            onSubmit={submit}
            isLoading={isLoading}
        >
            <div className="flex flex-col gap-4">
                {(errors.application || errors.quantity) && (
                    <p className="m-0 text-xs text-error" role="alert">
                        {errors.application ?? errors.quantity}
                    </p>
                )}
                <div className="flex flex-wrap items-end gap-4">
                    <div className="flex flex-col gap-1">
                        <span className="text-[14px] font-medium text-text-heading">
                            Cantidad
                        </span>
                        <div className="flex h-9 items-center rounded-[10px] border border-input-border">
                            <button
                                type="button"
                                aria-label="Menos"
                                onClick={() =>
                                    setQuantity((q) => Math.max(1, q - 1))
                                }
                                className="h-full cursor-pointer px-2 text-text-secondary"
                            >
                                <Minus className="h-4 w-4" />
                            </button>
                            <span className="w-8 text-center font-semibold tabular-nums">
                                {quantity}
                            </span>
                            <button
                                type="button"
                                aria-label="Más"
                                onClick={() => setQuantity((q) => q + 1)}
                                className="h-full cursor-pointer px-2 text-text-secondary"
                            >
                                <Plus className="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                    {isMed && (
                        <FormField
                            as="select"
                            name="route"
                            label="Vía"
                            value={route}
                            onChange={(e) => setRoute(e.target.value)}
                            className="w-[160px]"
                        >
                            {routes.map((r) => (
                                <option key={r} value={r}>
                                    {r}
                                </option>
                            ))}
                        </FormField>
                    )}
                </div>
                {!application.brought_by_patient && (
                    <p className="m-0 rounded-[10px] bg-accent-bg px-3 py-2 text-[13px] text-accent-fg">
                        {diff > 0 && `Se descontarán ${diff} más del almacén. `}
                        {diff < 0 && `Vuelven ${-diff} al almacén. `}
                        Cargo a la cuenta:{' '}
                        <strong>{formatMoney(unitPrice * quantity)}</strong>.
                    </p>
                )}
            </div>
        </FormDialog>
    );
}
