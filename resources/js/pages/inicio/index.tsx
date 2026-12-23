import { Link } from '@inertiajs/react';
import { Activity, Clock, DollarSign, Users } from 'lucide-react';
import StatCard from '@/components/cemerog/StatCard';
import StatusBadge from '@/components/cemerog/StatusBadge';
import { useCan } from '@/hooks/use-can';
import { formatMoney } from '@/lib/money';
import { ageLabel } from '@/lib/patient';
import MedicationSaleBox from './components/MedicationSaleBox';
import { caja, citas, lab, registro, tablero } from '@/routes';

export type DashboardStats = {
    attentions: number;
    /** % against yesterday; null without data of yesterday */
    attentions_trend: number | null;
    waiting: number;
    /** Centavos; null when the user does not see the money */
    billed: number | null;
    billed_trend: number | null;
    pending: number | null;
};

export type LatestAttention = {
    id: number;
    label: string;
    patient: string;
    age: number | null;
    reason: string | null;
    doctor: string;
    time: string;
    status: 'espera' | 'en_consulta' | 'atendido' | 'no_asistio';
};

export type TodayAppointment = {
    id: number;
    time: string | null;
    patient: string;
    doctor: string;
    specialty: string;
    status: 'pendiente' | 'confirmada' | 'en_lista' | 'atendida' | 'no_asistio';
};

type Props = {
    greeting?: string;
    date_label?: string;
    stats?: DashboardStats;
    latest_attentions?: LatestAttention[];
    appointments?: TodayAppointment[];
    /** Venta de medicamentos, for whoever can sell */
    pharmacy?: { shift_open: boolean } | null;
};

const EMPTY_STATS: DashboardStats = {
    attentions: 0,
    attentions_trend: null,
    waiting: 0,
    billed: null,
    billed_trend: null,
    pending: null,
};

/** The state of a turn as the badges of the app show it */
function TurnBadge({ status }: { status: LatestAttention['status'] }) {
    switch (status) {
        case 'espera':
            return <StatusBadge state="espera" />;
        case 'en_consulta':
            return <StatusBadge state="consulta" />;
        case 'atendido':
            return <StatusBadge state="cita-atendida" label="Atendido" />;
        case 'no_asistio':
            return <StatusBadge state="cita-no_asistio" label="No asistió" />;
    }
}

const card =
    'min-w-0 overflow-hidden rounded-[14px] border border-card-border bg-white';
const cardHead =
    'flex items-center justify-between border-b border-divider px-5 py-[14px]';
const cardTitle = 'font-serif text-[16px] font-semibold text-text-heading';
const cardLink = 'text-[13px] font-medium text-primary hover:underline';
const th =
    'h-10 border-b border-accent-tip-border bg-table-header-bg px-3 text-left text-[11.5px] font-semibold tracking-[.05em] whitespace-nowrap text-table-header-text uppercase';
const td = 'border-b border-divider px-3 py-[10px] align-middle';

/** Inicio: the summary of the day, from the database */
export default function InicioIndex({
    greeting = '',
    date_label = '',
    stats = EMPTY_STATS,
    latest_attentions = [],
    appointments = [],
    pharmacy = null,
}: Props) {
    const can = useCan();
    const trend = (value: number | null) =>
        value === null ? undefined : { value, label: 'vs ayer' };

    return (
        <div className="flex flex-col gap-5">
            <div>
                <h1 className="m-0 font-serif text-[26px] font-semibold text-text-heading">
                    {greeting}
                </h1>
                <p className="mt-1 mb-0 text-text-secondary">
                    Resumen del día · {date_label}
                </p>
            </div>

            <div className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3">
                <StatCard
                    label="Atenciones hoy"
                    value={stats.attentions}
                    icon={Users}
                    trend={trend(stats.attentions_trend)}
                />
                <StatCard
                    label="En espera"
                    value={stats.waiting}
                    icon={Clock}
                />
                {stats.billed !== null && (
                    <StatCard
                        label="Facturado hoy"
                        value={formatMoney(stats.billed)}
                        icon={DollarSign}
                        trend={trend(stats.billed_trend)}
                    />
                )}
                {stats.pending !== null && (
                    <StatCard
                        label="Pendiente de cobro"
                        value={formatMoney(stats.pending)}
                        icon={Activity}
                    />
                )}
            </div>

            <div className="flex flex-wrap items-start gap-4">
                <section
                    aria-label="Últimas atenciones del día"
                    className={`${card} flex-[1_1_420px]`}
                >
                    <div className={cardHead}>
                        <span className={cardTitle}>
                            Últimas atenciones del día
                        </span>
                        {can('module.tablero.access') && (
                            <Link href={tablero()} className={cardLink}>
                                Ver tablero →
                            </Link>
                        )}
                    </div>
                    {latest_attentions.length === 0 ? (
                        <p className="m-0 px-5 py-8 text-center text-[13px] text-muted">
                            Aún no hay atenciones hoy.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse">
                                <thead>
                                    <tr>
                                        <th className={th}>Turno</th>
                                        <th className={th}>Paciente</th>
                                        <th className={th}>Médico</th>
                                        <th className={th}>Llegada</th>
                                        <th className={th}>Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {latest_attentions.map((a) => (
                                        <tr key={a.id}>
                                            <td
                                                className={`${td} font-mono text-[13px] font-semibold whitespace-nowrap text-text-heading`}
                                            >
                                                {a.label}
                                            </td>
                                            <td className={td}>
                                                <div className="font-medium text-text-heading">
                                                    {a.patient}
                                                </div>
                                                <div className="text-[12px] text-muted">
                                                    {[ageLabel(a.age), a.reason]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </div>
                                            </td>
                                            <td
                                                className={`${td} text-[13px] text-text-secondary`}
                                            >
                                                {a.doctor}
                                            </td>
                                            <td
                                                className={`${td} text-[13px] whitespace-nowrap tabular-nums`}
                                            >
                                                {a.time}
                                            </td>
                                            <td
                                                className={`${td} whitespace-nowrap`}
                                            >
                                                <TurnBadge status={a.status} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                {pharmacy && (
                    <MedicationSaleBox shiftOpen={pharmacy.shift_open} />
                )}

                {can('module.citas.access') && (
                    <section
                        aria-label="Citas de hoy"
                        className={`${card} flex-[1_1_320px]`}
                    >
                        <div className={cardHead}>
                            <span className={cardTitle}>Citas de hoy</span>
                            <Link href={citas()} className={cardLink}>
                                Ver agenda →
                            </Link>
                        </div>
                        {appointments.length === 0 ? (
                            <p className="m-0 px-5 py-8 text-center text-[13px] text-muted">
                                No hay citas para hoy.
                            </p>
                        ) : (
                            appointments.map((c) => (
                                <div
                                    key={c.id}
                                    className="flex items-center gap-3 border-b border-divider px-5 py-3 last:border-b-0"
                                >
                                    <span className="inline-flex h-7 min-w-[64px] flex-none items-center justify-center rounded-lg bg-app-bg px-2 text-[12.5px] font-semibold text-text-heading tabular-nums">
                                        {c.time ?? 'Sin hora'}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <div className="font-medium text-text-heading">
                                            {c.patient}
                                        </div>
                                        <div className="text-[12.5px] text-muted">
                                            {c.doctor} · {c.specialty}
                                        </div>
                                    </div>
                                    <StatusBadge state={`cita-${c.status}`} />
                                </div>
                            ))
                        )}
                    </section>
                )}
            </div>

            <div className="flex flex-wrap gap-2">
                {[
                    {
                        label: 'Nueva atención',
                        href: registro.url(),
                        permission: 'module.registro.access',
                    },
                    {
                        label: 'Tablero',
                        href: tablero.url(),
                        permission: 'module.tablero.access',
                    },
                    {
                        label: 'Caja',
                        href: caja.url(),
                        permission: 'module.caja.access',
                    },
                    {
                        label: 'Laboratorio',
                        href: lab.url(),
                        permission: 'module.lab.access',
                    },
                ]
                    .filter((a) => can(a.permission))
                    .map((a) => (
                        <Link
                            key={a.href}
                            href={a.href}
                            className="inline-flex h-9 items-center rounded-[10px] border border-secondary-border bg-secondary-bg px-[14px] text-[14px] font-medium whitespace-nowrap text-text-body hover:bg-accent-bg"
                        >
                            {a.label}
                        </Link>
                    ))}
            </div>
        </div>
    );
}
