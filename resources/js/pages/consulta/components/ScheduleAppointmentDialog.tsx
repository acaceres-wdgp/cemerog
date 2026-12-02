import React, { FormEvent, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { addDays, addMonths, format } from 'date-fns';
import FormDialog from '@/components/cemerog/FormDialog';
import FormField from '@/components/cemerog/FormField';
import { cn } from '@/lib/utils';

export type UpcomingAppointment = {
    id: number;
    date: string;
    time: string | null;
    doctor: string | null;
    type: string;
};

const ymd = (d: Date) => format(d, 'yyyy-MM-dd');

/** Usual follow-up intervals, one click away */
const QUICK = [
    { label: 'En 1 semana', date: () => addDays(new Date(), 7) },
    { label: 'En 2 semanas', date: () => addDays(new Date(), 14) },
    { label: 'En 1 mes', date: () => addMonths(new Date(), 1) },
    { label: 'En 3 meses', date: () => addMonths(new Date(), 3) },
];

/**
 * Consulta › «Agendar cita»: the next appointment of the patient being
 * attended, with the doctor attending. It shows up in Citas as pending.
 */
export default function ScheduleAppointmentDialog({
    open,
    onClose,
    url,
    subtitle,
    upcoming,
}: {
    open: boolean;
    onClose: () => void;
    url: string;
    subtitle: string;
    upcoming: UpcomingAppointment[];
}) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const [date, setDate] = useState('');
    const [time, setTime] = useState('');
    const [type, setType] = useState('seguimiento');
    const [notes, setNotes] = useState('');
    const [isLoading, setIsLoading] = useState(false);
    const today = ymd(new Date());

    const close = () => {
        setDate('');
        setTime('');
        setType('seguimiento');
        setNotes('');
        onClose();
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (date === '' || isLoading) return;
        setIsLoading(true);
        router.post(
            url,
            {
                appointment_date: date,
                appointment_time: time || null,
                type,
                notes: notes.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: close,
                onFinish: () => setIsLoading(false),
            },
        );
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={(o) => !o && close()}
            title="Agendar cita"
            description={subtitle}
            submitLabel="Agendar cita"
            onSubmit={submit}
            isLoading={isLoading}
            submitDisabled={date === ''}
            maxWidth="sm:max-w-lg"
        >
            <div className="flex flex-col gap-4">
                {upcoming.length > 0 && (
                    <section
                        aria-label="Próximas citas"
                        className="rounded-[10px] border border-divider bg-list-row-bg px-3 py-2"
                    >
                        <p className="m-0 mb-1 text-[12.5px] font-semibold text-text-heading">
                            Ya tiene{' '}
                            {upcoming.length === 1
                                ? 'una cita agendada'
                                : `${upcoming.length} citas agendadas`}
                        </p>
                        <ul className="m-0 list-none p-0 text-[13px] text-text-secondary">
                            {upcoming.map((a) => (
                                <li key={a.id}>
                                    {a.date}
                                    {a.time ? ` · ${a.time}` : ''} · {a.type}
                                    {a.doctor ? ` · ${a.doctor}` : ''}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <div className="flex flex-wrap gap-1.5">
                    {QUICK.map((q) => {
                        const value = ymd(q.date());
                        return (
                            <button
                                key={q.label}
                                type="button"
                                onClick={() => setDate(value)}
                                aria-pressed={date === value}
                                className={cn(
                                    'h-8 cursor-pointer rounded-full border px-3 text-[12.5px] font-medium',
                                    date === value
                                        ? 'border-primary bg-accent-bg text-primary'
                                        : 'border-secondary-border bg-secondary-bg text-text-body hover:bg-accent-bg',
                                )}
                            >
                                {q.label}
                            </button>
                        );
                    })}
                </div>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <FormField
                        type="date"
                        name="appointment_date"
                        label="Fecha"
                        required
                        min={today}
                        value={date}
                        onChange={(e) => setDate(e.target.value)}
                        error={errors.appointment_date}
                    />
                    <FormField
                        type="time"
                        name="appointment_time"
                        label="Hora (opcional)"
                        value={time}
                        onChange={(e) => setTime(e.target.value)}
                        error={errors.appointment_time}
                    />
                </div>
                <FormField
                    as="select"
                    name="type"
                    label="Tipo"
                    value={type}
                    onChange={(e) => setType(e.target.value)}
                    error={errors.type}
                >
                    <option value="seguimiento">Seguimiento</option>
                    <option value="consulta">Consulta</option>
                    <option value="primera_vez">Primera vez</option>
                </FormField>
                <FormField
                    as="textarea"
                    name="notes"
                    label="Notas (opcional)"
                    rows={2}
                    placeholder="Ej.: traer resultados de laboratorio"
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                    error={errors.notes}
                />
            </div>
        </FormDialog>
    );
}
