import React, { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { format } from 'date-fns';
import { Ban, FileSpreadsheet, Pencil, Plus, Search, Tags } from 'lucide-react';
import CategoriesDialog from '@/components/catalog/CategoriesDialog';
import { parseDateOnly } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import * as cats from '@/routes/gastos/categorias';
import ExpenseDialog from './components/ExpenseDialog';
import SummaryTable from './components/SummaryTable';
import VoidExpenseDialog from './components/VoidExpenseDialog';
import type {
    ExpenseFilters,
    ExpenseRow,
    GastosProps,
    PaymentMethod,
} from './types';

const control =
    'h-9 rounded-[10px] border border-input-border bg-white px-2 text-[13px] outline-none focus:border-primary';

function url(filters: ExpenseFilters, path = '/gastos'): string {
    const query = new URLSearchParams();
    query.set('desde', filters.desde);
    query.set('hasta', filters.hasta);
    if (filters.categoria !== null)
        query.set('categoria', String(filters.categoria));
    if (filters.metodo !== null) query.set('metodo', filters.metodo);
    if (filters.q !== '') query.set('q', filters.q);

    return `${path}?${query.toString()}`;
}

/** Caja › Gastos: what the clinic spends, by category and payment method */
export default function GastosIndex({
    expenses,
    totals,
    summary,
    filters,
    categories,
    category_items,
    suppliers,
    methods,
    can_manage,
    cash,
    today,
}: GastosProps) {
    const [adding, setAdding] = useState(false);
    const [managing, setManaging] = useState(false);
    const [editing, setEditing] = useState<ExpenseRow | null>(null);
    const [voiding, setVoiding] = useState<ExpenseRow | null>(null);
    const [bySummary, setBySummary] = useState(false);
    const [search, setSearch] = useState(filters.q);
    // Caja pays cash from its own open shift
    const canAdd = can_manage || cash !== null;

    const visit = (next: Partial<ExpenseFilters>) =>
        router.get(
            url({ ...filters, ...next }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );

    // Search once the user stops typing
    const typed = useRef(false);
    useEffect(() => {
        if (!typed.current) return;
        const timer = setTimeout(() => visit({ q: search.trim() }), 350);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center gap-2">
                <label className="flex h-9 w-[240px] items-center gap-2 rounded-[10px] border border-input-border bg-white px-3 focus-within:border-primary">
                    <Search className="h-4 w-4 text-muted" />
                    <input
                        value={search}
                        onChange={(e) => {
                            typed.current = true;
                            setSearch(e.target.value);
                        }}
                        placeholder="Buscar descripción, pagado a…"
                        aria-label="Buscar gasto"
                        className="w-full border-0 bg-transparent text-[13px] outline-none"
                    />
                </label>
                <label className="flex items-center gap-1.5 text-[13px]">
                    <span className="text-text-secondary">Desde</span>
                    <input
                        type="date"
                        aria-label="Desde"
                        value={filters.desde}
                        max={filters.hasta}
                        onChange={(e) =>
                            e.target.value && visit({ desde: e.target.value })
                        }
                        className={control}
                    />
                </label>
                <label className="flex items-center gap-1.5 text-[13px]">
                    <span className="text-text-secondary">Hasta</span>
                    <input
                        type="date"
                        aria-label="Hasta"
                        value={filters.hasta}
                        min={filters.desde}
                        onChange={(e) =>
                            e.target.value && visit({ hasta: e.target.value })
                        }
                        className={control}
                    />
                </label>
                <select
                    aria-label="Categoría"
                    value={filters.categoria ?? ''}
                    onChange={(e) =>
                        visit({
                            categoria:
                                e.target.value === ''
                                    ? null
                                    : Number(e.target.value),
                        })
                    }
                    className={`${control} max-w-[220px] cursor-pointer`}
                >
                    <option value="">Todas las categorías</option>
                    {categories.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                        </option>
                    ))}
                </select>
                <select
                    aria-label="Forma de pago"
                    value={filters.metodo ?? ''}
                    onChange={(e) =>
                        visit({
                            metodo:
                                e.target.value === ''
                                    ? null
                                    : (e.target.value as PaymentMethod),
                        })
                    }
                    className={`${control} cursor-pointer`}
                >
                    <option value="">Todas las formas de pago</option>
                    {(Object.keys(methods) as PaymentMethod[]).map((m) => (
                        <option key={m} value={m}>
                            {methods[m]}
                        </option>
                    ))}
                </select>
                <div className="ml-auto flex gap-2">
                    {can_manage && (
                        <button
                            type="button"
                            onClick={() => setManaging(true)}
                            className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] border border-secondary-border bg-secondary-bg px-[14px] font-medium text-text-body hover:bg-accent-bg"
                        >
                            <Tags className="h-4 w-4" />
                            Categorías
                        </button>
                    )}
                    <button
                        type="button"
                        disabled={!canAdd}
                        onClick={() => setAdding(true)}
                        className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-[10px] bg-primary px-[14px] font-medium text-white hover:bg-primary-hover disabled:cursor-not-allowed disabled:bg-primary-disabled"
                    >
                        <Plus className="h-4 w-4" />
                        Nuevo gasto
                    </button>
                </div>
            </div>

            {!canAdd && (
                <p className="m-0 rounded-[10px] border border-card-border bg-white px-4 py-3 text-[13px] text-text-secondary">
                    Abre tu turno de caja en Facturación para registrar gastos
                    pagados con efectivo.
                </p>
            )}

            <div className="flex flex-wrap gap-3">
                <div className="min-w-[200px] rounded-[12px] border border-card-border bg-white px-4 py-3">
                    <div className="text-[12px] text-text-secondary">
                        Total del periodo
                    </div>
                    <div className="font-serif text-[22px] font-semibold text-text-heading tabular-nums">
                        {formatMoney(totals.total)}
                    </div>
                    <div className="text-[12px] text-muted">
                        {totals.count} {totals.count === 1 ? 'gasto' : 'gastos'}
                    </div>
                </div>
                {(Object.keys(methods) as PaymentMethod[])
                    .filter((m) => totals.by_method[m] > 0)
                    .map((m) => (
                        <div
                            key={m}
                            className="min-w-[160px] rounded-[12px] border border-card-border bg-white px-4 py-3"
                        >
                            <div className="text-[12px] text-text-secondary">
                                {methods[m]}
                            </div>
                            <div className="text-[16px] font-semibold text-text-heading tabular-nums">
                                {formatMoney(totals.by_method[m])}
                            </div>
                        </div>
                    ))}
            </div>

            <div className="flex items-center gap-2">
                <div className="inline-flex rounded-[10px] border border-card-border bg-white p-0.5 text-[13px]">
                    {(['Lista', 'Por categoría'] as const).map((label, i) => (
                        <button
                            key={label}
                            type="button"
                            aria-pressed={bySummary === (i === 1)}
                            onClick={() => setBySummary(i === 1)}
                            className="h-8 cursor-pointer rounded-[8px] px-3 font-medium text-text-secondary aria-pressed:bg-accent-bg aria-pressed:text-primary"
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <a
                    href={url(filters, '/gastos/exportar')}
                    download
                    className="ml-auto inline-flex h-9 items-center gap-2 rounded-[10px] border border-secondary-border bg-secondary-bg px-[14px] text-[13px] font-medium whitespace-nowrap text-text-body hover:bg-accent-bg"
                >
                    <FileSpreadsheet className="h-4 w-4" />
                    Exportar a Excel
                </a>
            </div>

            {bySummary ? (
                <SummaryTable summary={summary} />
            ) : (
                <div className="overflow-x-auto rounded-[14px] border border-card-border bg-white">
                    <table className="w-full border-collapse text-[13.5px]">
                        <thead>
                            <tr className="border-b border-card-border bg-app-bg text-left text-[11.5px] tracking-wide text-text-secondary uppercase">
                                <th className="px-4 py-3 font-semibold">
                                    Fecha
                                </th>
                                <th className="px-4 py-3 font-semibold">
                                    Categoría
                                </th>
                                <th className="px-4 py-3 font-semibold">
                                    Descripción
                                </th>
                                <th className="px-4 py-3 font-semibold">
                                    Forma de pago
                                </th>
                                <th className="px-4 py-3 text-right font-semibold">
                                    Monto
                                </th>
                                <th className="px-4 py-3 font-semibold">
                                    Registró
                                </th>
                                <th className="px-4 py-3">
                                    <span className="sr-only">Acciones</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {expenses.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-4 py-10 text-center text-muted"
                                    >
                                        No hay gastos en este periodo.
                                    </td>
                                </tr>
                            )}
                            {expenses.map((e) => (
                                <tr
                                    key={e.id}
                                    className={`border-b border-divider last:border-b-0 ${e.voided ? 'text-muted' : ''}`}
                                >
                                    <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                                        {format(
                                            parseDateOnly(e.spent_on),
                                            'dd/MM/yyyy',
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-text-secondary">
                                        {e.category}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div
                                            className={
                                                e.voided
                                                    ? 'font-medium line-through'
                                                    : 'font-medium text-text-heading'
                                            }
                                        >
                                            {e.description}
                                        </div>
                                        {(e.payee || e.reference) && (
                                            <div className="text-[12px] text-muted">
                                                {[e.payee, e.reference]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </div>
                                        )}
                                        {e.voided && (
                                            <div className="mt-1 text-[12px] text-error">
                                                <span className="mr-1 rounded bg-error-bg px-1.5 py-0.5 font-semibold">
                                                    Anulado
                                                </span>
                                                {e.void_reason}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap">
                                        {methods[e.payment_method]}
                                    </td>
                                    <td
                                        className={`px-4 py-3 text-right font-semibold whitespace-nowrap tabular-nums ${e.voided ? 'line-through' : ''}`}
                                    >
                                        {formatMoney(e.amount)}
                                    </td>
                                    <td className="px-4 py-3 text-text-secondary">
                                        {e.created_by}
                                    </td>
                                    <td className="px-2 py-3 text-right whitespace-nowrap">
                                        {e.can_edit && (
                                            <button
                                                type="button"
                                                aria-label={`Editar ${e.description}`}
                                                title="Editar"
                                                onClick={() => setEditing(e)}
                                                className="rounded-md p-1.5 text-text-secondary hover:bg-app-bg hover:text-primary"
                                            >
                                                <Pencil className="size-4" />
                                            </button>
                                        )}
                                        {e.can_void && (
                                            <button
                                                type="button"
                                                aria-label={`Anular ${e.description}`}
                                                title="Anular"
                                                onClick={() => setVoiding(e)}
                                                className="rounded-md p-1.5 text-text-secondary hover:bg-error-bg hover:text-error"
                                            >
                                                <Ban className="size-4" />
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {adding && (
                <ExpenseDialog
                    open={adding}
                    onOpenChange={setAdding}
                    categories={categories}
                    suppliers={suppliers}
                    methods={methods}
                    canManage={can_manage}
                    cash={cash}
                    today={today}
                />
            )}
            {editing && (
                <ExpenseDialog
                    key={editing.id}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                    editing={editing}
                    categories={categories}
                    suppliers={suppliers}
                    methods={methods}
                    canManage={can_manage}
                    cash={cash}
                    today={today}
                />
            )}
            {voiding && (
                <VoidExpenseDialog
                    expense={voiding}
                    onClose={() => setVoiding(null)}
                />
            )}
            {can_manage && (
                <CategoriesDialog
                    open={managing}
                    onOpenChange={setManaging}
                    title="Categorías de gastos"
                    description="Ordenan los gastos y sus reportes. Al renombrar una, sus gastos la siguen."
                    placeholder="Ej.: Seguridad"
                    items={category_items}
                    noun={{
                        one: 'gasto',
                        many: 'gastos',
                        inUse: 'Tiene gastos: no se puede eliminar',
                    }}
                    routes={{
                        store: cats.store.url(),
                        update: (id) => cats.update.url(id),
                        move: (id) => cats.move.url(id),
                        destroy: (id) => cats.destroy.url(id),
                    }}
                />
            )}
        </div>
    );
}
