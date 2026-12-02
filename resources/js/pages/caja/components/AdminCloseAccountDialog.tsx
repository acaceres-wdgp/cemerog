import React, { FormEvent, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import FormDialog from '@/components/cemerog/FormDialog';
import FormField from '@/components/cemerog/FormField';
import { cn } from '@/lib/utils';
import caja from '@/routes/caja';
import type { BillableAccount } from '../types';

type Action = 'facturar' | 'anular';

const OPTIONS: { value: Action; title: string; text: string }[] = [
    {
        value: 'facturar',
        title: 'Pasar a facturar',
        text: 'El paciente sí fue atendido. Los turnos quedan como atendidos y la cuenta pasa a Pendientes de facturar.',
    },
    {
        value: 'anular',
        title: 'Anular la cuenta',
        text: 'No se le dio el servicio. Los turnos quedan como «No asistió» y la cuenta no se cobra.',
    },
];

/**
 * Caja › «En atención»: an administrator closes an account of an earlier
 * day that stayed open, to bill it or to void it, with a reason.
 */
export default function AdminCloseAccountDialog({
    account,
    onClose,
}: {
    account: BillableAccount;
    onClose: () => void;
}) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const [action, setAction] = useState<Action | null>(null);
    const [reason, setReason] = useState('');
    const [isLoading, setIsLoading] = useState(false);

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (action === null || reason.trim() === '' || isLoading) return;
        setIsLoading(true);
        router.post(
            caja.accounts.adminClose.url(account.id),
            { action, reason: reason.trim() },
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
            onOpenChange={(o) => !o && onClose()}
            title="Cerrar cuenta"
            description={`${account.patient.full_name} · Atención del ${account.service_date}`}
            submitLabel={
                action === 'anular' ? 'Anular cuenta' : 'Cerrar cuenta'
            }
            onSubmit={submit}
            isLoading={isLoading}
            submitDisabled={action === null || reason.trim() === ''}
        >
            <div className="flex flex-col gap-3">
                {errors.account && (
                    <p className="m-0 text-xs text-error" role="alert">
                        {errors.account}
                    </p>
                )}
                <div
                    role="radiogroup"
                    aria-label="Qué hacer con la cuenta"
                    className="flex flex-col gap-2"
                >
                    {OPTIONS.map((o) => (
                        <button
                            key={o.value}
                            type="button"
                            role="radio"
                            aria-checked={action === o.value}
                            onClick={() => setAction(o.value)}
                            className={cn(
                                'cursor-pointer rounded-[10px] border px-3 py-2 text-left',
                                action === o.value
                                    ? 'border-primary bg-accent-bg'
                                    : 'border-secondary-border bg-white hover:bg-accent-bg',
                            )}
                        >
                            <div className="text-[14px] font-semibold text-text-heading">
                                {o.title}
                            </div>
                            <div className="text-[13px] text-text-secondary">
                                {o.text}
                            </div>
                        </button>
                    ))}
                </div>
                {errors.action && (
                    <p className="m-0 text-xs text-error" role="alert">
                        {errors.action}
                    </p>
                )}
                <FormField
                    as="textarea"
                    name="reason"
                    label="Motivo"
                    required
                    rows={2}
                    placeholder="Ej.: el paciente se fue sin ser atendido"
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    error={errors.reason}
                />
            </div>
        </FormDialog>
    );
}
