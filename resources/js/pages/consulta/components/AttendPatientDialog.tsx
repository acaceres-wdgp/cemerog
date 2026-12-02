import React, { FormEvent, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import FormDialog from '@/components/cemerog/FormDialog';
import FormField from '@/components/cemerog/FormField';
import PatientSearch, {
    type PatientResult,
} from '@/components/cemerog/PatientSearch';
import SegmentedControl from '@/components/cemerog/SegmentedControl';
import { MaskedInput } from '@/components/cemerog/masked-input';
import { cn } from '@/lib/utils';
import consulta from '@/routes/consulta';

type Mode = 'existente' | 'nuevo';

const DOCUMENT_TYPES = [
    { value: 'cedula', label: 'Cédula dominicana' },
    { value: 'pasaporte', label: 'Pasaporte' },
    { value: 'cedula_extranjera', label: 'Cédula extranjera' },
    { value: 'no_tiene', label: 'No tiene identificación' },
] as const;

const EMPTY = {
    document_type: 'cedula',
    document_number: '',
    first_names: '',
    last_names: '',
    birth_date: '',
    sex: '',
    phone: '',
    allergies: '',
};

const inputCls =
    'box-border h-9 w-full rounded-md border px-3 text-sm text-text-body outline-none focus:border-primary focus:ring-2 focus:ring-primary';

/**
 * Consulta › «Atender paciente»: the doctor picks an existing patient or
 * registers a new one, and the consultation starts right away (no queue).
 */
export default function AttendPatientDialog({
    open,
    onClose,
}: {
    open: boolean;
    onClose: () => void;
}) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const [mode, setMode] = useState<Mode>('existente');
    const [selected, setSelected] = useState<PatientResult | null>(null);
    const [query, setQuery] = useState('');
    const [form, setForm] = useState(EMPTY);
    const [notes, setNotes] = useState('');
    const [isLoading, setIsLoading] = useState(false);
    const set = (patch: Partial<typeof EMPTY>) =>
        setForm((f) => ({ ...f, ...patch }));

    const needsDocument = form.document_type !== 'no_tiene';
    const canSubmit =
        mode === 'existente'
            ? selected !== null
            : form.first_names.trim() !== '' &&
              form.last_names.trim() !== '' &&
              form.birth_date !== '' &&
              form.sex !== '' &&
              form.phone.trim() !== '' &&
              (!needsDocument || form.document_number.trim() !== '');

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!canSubmit || isLoading) return;
        setIsLoading(true);
        const payload =
            mode === 'existente'
                ? { patient_id: selected?.id, notes }
                : {
                      ...form,
                      document_number: needsDocument
                          ? form.document_number
                          : null,
                      allergies: form.allergies.trim() || null,
                      notes,
                  };
        router.post(consulta.atender.url(), payload, {
            preserveScroll: true,
            onSuccess: onClose,
            onFinish: () => setIsLoading(false),
        });
    };

    const err = (field: string) =>
        errors[field] ? (
            <span className="text-xs text-error" role="alert">
                {errors[field]}
            </span>
        ) : null;

    return (
        <FormDialog
            open={open}
            onOpenChange={(o) => !o && onClose()}
            title="Atender paciente"
            description="Sin pasar por la cola: el paciente entra directo a tu consulta y se carga la consulta a su cuenta."
            submitLabel="Iniciar consulta"
            onSubmit={submit}
            isLoading={isLoading}
            submitDisabled={!canSubmit}
            maxWidth="sm:max-w-xl"
        >
            <div className="flex flex-col gap-4">
                <SegmentedControl<Mode>
                    segments={[
                        { value: 'existente', label: 'Paciente existente' },
                        { value: 'nuevo', label: 'Paciente nuevo' },
                    ]}
                    value={mode}
                    onChange={setMode}
                    className="self-start"
                />

                {errors.doctor_id && (
                    <p
                        className="m-0 rounded-[10px] border border-error-border bg-error-bg px-3 py-2 text-[13px] text-error"
                        role="alert"
                    >
                        {errors.doctor_id}
                    </p>
                )}

                {mode === 'existente' ? (
                    <div className="flex flex-col gap-1.5">
                        <span className="text-sm font-medium text-text-heading">
                            Paciente <span className="text-error">*</span>
                        </span>
                        <PatientSearch
                            selected={selected}
                            query={query}
                            onQueryChange={setQuery}
                            onSelect={(p) => {
                                setSelected(p);
                                setQuery('');
                            }}
                            onClear={() => {
                                setSelected(null);
                                setQuery('');
                            }}
                            error={errors.patient_id}
                            endpoint={consulta.pacientes.buscar.url()}
                            placeholder="Buscar por nombre, cédula o teléfono…"
                            ariaLabel="Buscar paciente"
                        />
                        <span className="text-[12.5px] text-muted">
                            ¿No aparece? Regístralo en «Paciente nuevo».
                        </span>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <FormField
                            name="first_names"
                            label="Nombres"
                            required
                            value={form.first_names}
                            onChange={(e) =>
                                set({ first_names: e.target.value })
                            }
                            error={errors.first_names}
                        />
                        <FormField
                            name="last_names"
                            label="Apellidos"
                            required
                            value={form.last_names}
                            onChange={(e) =>
                                set({ last_names: e.target.value })
                            }
                            error={errors.last_names}
                        />
                        <FormField
                            as="select"
                            name="document_type"
                            label="Tipo de documento"
                            required
                            value={form.document_type}
                            onChange={(e) =>
                                set({
                                    document_type: e.target.value,
                                    document_number: '',
                                })
                            }
                            error={errors.document_type}
                        >
                            {DOCUMENT_TYPES.map((d) => (
                                <option key={d.value} value={d.value}>
                                    {d.label}
                                </option>
                            ))}
                        </FormField>
                        <label className="flex flex-col gap-1.5 text-sm font-medium text-text-heading">
                            <span>
                                Número de documento
                                {needsDocument && (
                                    <span className="ml-1 text-error">*</span>
                                )}
                            </span>
                            {form.document_type === 'cedula' ? (
                                <MaskedInput
                                    mask="000-0000000-0"
                                    value={form.document_number}
                                    onChange={(v) =>
                                        set({ document_number: v })
                                    }
                                    placeholder="000-0000000-0"
                                    aria-label="Número de documento"
                                    className={cn(
                                        inputCls,
                                        errors.document_number
                                            ? 'border-error-border'
                                            : 'border-input-border',
                                    )}
                                />
                            ) : (
                                <input
                                    value={form.document_number}
                                    onChange={(e) =>
                                        set({
                                            document_number: e.target.value,
                                        })
                                    }
                                    disabled={!needsDocument}
                                    aria-label="Número de documento"
                                    className={cn(
                                        inputCls,
                                        'disabled:bg-surface',
                                        errors.document_number
                                            ? 'border-error-border'
                                            : 'border-input-border',
                                    )}
                                />
                            )}
                            {err('document_number')}
                        </label>
                        <FormField
                            type="date"
                            name="birth_date"
                            label="Fecha de nacimiento"
                            required
                            value={form.birth_date}
                            onChange={(e) =>
                                set({ birth_date: e.target.value })
                            }
                            error={errors.birth_date}
                        />
                        <FormField
                            as="select"
                            name="sex"
                            label="Sexo"
                            required
                            value={form.sex}
                            onChange={(e) => set({ sex: e.target.value })}
                            error={errors.sex}
                        >
                            <option value="">Elegir…</option>
                            <option value="F">Femenino</option>
                            <option value="M">Masculino</option>
                        </FormField>
                        <label className="flex flex-col gap-1.5 text-sm font-medium text-text-heading">
                            <span>
                                Teléfono
                                <span className="ml-1 text-error">*</span>
                            </span>
                            <MaskedInput
                                mask="000-000-0000"
                                value={form.phone}
                                onChange={(v) => set({ phone: v })}
                                placeholder="809-000-0000"
                                aria-label="Teléfono"
                                className={cn(
                                    inputCls,
                                    errors.phone
                                        ? 'border-error-border'
                                        : 'border-input-border',
                                )}
                            />
                            {err('phone')}
                        </label>
                        <FormField
                            name="allergies"
                            label="Alergias"
                            placeholder="Ninguna conocida"
                            value={form.allergies}
                            onChange={(e) => set({ allergies: e.target.value })}
                            error={errors.allergies}
                        />
                    </div>
                )}

                <FormField
                    as="textarea"
                    name="notes"
                    label="Motivo de la consulta"
                    placeholder="Opcional"
                    rows={2}
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                    error={errors.notes}
                />
            </div>
        </FormDialog>
    );
}
