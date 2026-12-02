import React, { FormEvent, useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { toast } from 'sonner';
import FormDialog from '@/components/cemerog/FormDialog';
import FormField from '@/components/cemerog/FormField';
import { cn } from '@/lib/utils';
import * as instructionRoutes from '@/routes/emergencia/instructions';
import type { DoctorInstruction } from '../../types';
import { cardCls, headCls, secondaryBtn, titleCls } from './card';

function AddInstructionDialog({
    emergencyId,
    onClose,
}: {
    emergencyId: number;
    onClose: () => void;
}) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const [text, setText] = useState('');
    const [isLoading, setIsLoading] = useState(false);

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (text.trim() === '' || isLoading) return;
        setIsLoading(true);
        router.post(
            instructionRoutes.store.url(emergencyId),
            { text: text.trim() },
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
            title="Agregar instrucción"
            description="La verá al momento todo el equipo que tenga abierta la ficha de este paciente."
            submitLabel="Agregar instrucción"
            onSubmit={submit}
            isLoading={isLoading}
            submitDisabled={text.trim() === ''}
        >
            <FormField
                as="textarea"
                name="text"
                label="Instrucción"
                required
                rows={5}
                placeholder="Ej.: repetir troponina en 3 horas; si la presión baja de 90/60, avisarme"
                value={text}
                onChange={(e) => setText(e.target.value)}
                error={errors.text}
            />
        </FormDialog>
    );
}

/**
 * «Instrucciones del doctor»: the one given when sent from Consulta and the
 * ones added in Emergencia, newest first. The screen reloads them every few
 * seconds; the ones that arrive while it is open are marked «Nueva».
 */
export default function DoctorInstructionsCard({
    emergencyId,
    instructions,
    canAdd,
    fromConsulta,
}: {
    emergencyId: number;
    instructions: DoctorInstruction[];
    canAdd: boolean;
    fromConsulta: boolean;
}) {
    const me = (usePage().props as { auth?: { user?: { name?: string } } }).auth
        ?.user?.name;
    const [adding, setAdding] = useState(false);
    // What was already on screen when it opened is not «new»
    const seen = useRef(new Set(instructions.map((i) => i.id)));
    const [fresh, setFresh] = useState<Set<number>>(new Set());

    useEffect(() => {
        const arrived = instructions.filter((i) => !seen.current.has(i.id));
        if (arrived.length === 0) return;
        arrived.forEach((i) => seen.current.add(i.id));
        const fromOthers = arrived.filter((i) => i.author !== me);
        if (fromOthers.length === 0) return;
        setFresh((prev) => new Set([...prev, ...fromOthers.map((i) => i.id)]));
        toast.info(
            fromOthers.length === 1
                ? `Nueva instrucción de ${fromOthers[0].author}`
                : `${fromOthers.length} instrucciones nuevas`,
        );
    }, [instructions, me]);

    return (
        <section aria-label="Instrucciones del doctor" className={cardCls}>
            <div className={headCls}>
                <div>
                    <h2 className={titleCls}>Instrucciones del doctor</h2>
                    <p className="m-0 text-[13px] text-muted">
                        {instructions.length === 0
                            ? 'Se actualizan solas'
                            : `${instructions.length} ${instructions.length === 1 ? 'instrucción' : 'instrucciones'} · se actualizan solas`}
                    </p>
                </div>
                {canAdd && (
                    <button
                        type="button"
                        onClick={() => setAdding(true)}
                        className={secondaryBtn}
                    >
                        <Plus className="h-4 w-4" />
                        Agregar instrucción
                    </button>
                )}
            </div>
            {instructions.length === 0 ? (
                <p className="m-0 px-5 py-4 text-[13px] text-muted">
                    {fromConsulta
                        ? 'El médico no dejó instrucciones al pasar al paciente a emergencia.'
                        : 'Aún no hay instrucciones del médico.'}
                </p>
            ) : (
                <ol className="m-0 list-none p-0">
                    {instructions.map((i) => {
                        const isNew = fresh.has(i.id);
                        return (
                            <li
                                key={i.id}
                                className={cn(
                                    'border-b border-divider px-5 py-3 last:border-b-0',
                                    isNew && 'bg-accent-bg',
                                )}
                            >
                                <div className="mb-1 flex flex-wrap items-center gap-2 text-[12.5px] text-muted">
                                    <span className="font-medium text-text-heading">
                                        {i.author}
                                    </span>
                                    <span>· {i.at}</span>
                                    {i.source === 'consulta' && (
                                        <span>· al pasar desde Consulta</span>
                                    )}
                                    {isNew && (
                                        <span className="rounded-full bg-primary px-2 py-0.5 text-[11px] font-semibold text-white">
                                            Nueva
                                        </span>
                                    )}
                                </div>
                                <p className="m-0 text-[13.5px] whitespace-pre-line text-text-body">
                                    {i.text}
                                </p>
                            </li>
                        );
                    })}
                </ol>
            )}
            {adding && (
                <AddInstructionDialog
                    emergencyId={emergencyId}
                    onClose={() => setAdding(false)}
                />
            )}
        </section>
    );
}
