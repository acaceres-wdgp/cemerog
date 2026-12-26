import React, { FormEvent, useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Check, Minus, Plus, Search } from 'lucide-react';
import FormDialog from '@/components/cemerog/FormDialog';
import FormField from '@/components/cemerog/FormField';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import emergenciaRoutes from '@/routes/emergencia';
import type { ApplicationKind, CatalogItem } from '../../types';
import SelectedApplication, { type Selection } from './SelectedApplication';

/**
 * Aplicar medicamentos / Registrar insumos: one or several of the catalog,
 * each with its quantity and route, or one brought by the patient.
 */
export default function ApplyDialog({
    emergencyId,
    kind,
    catalog,
    routes,
    onClose,
    url,
}: {
    emergencyId: number;
    kind: ApplicationKind;
    catalog: CatalogItem[];
    routes: string[];
    onClose: () => void;
    /** Internamiento posts to its own route */
    url?: string;
}) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const itemErrors = Object.entries(errors)
        .filter(([key]) => key === 'items' || key.startsWith('items.'))
        .map(([, message]) => message);
    const isMed = kind === 'medicamento';
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState<Selection[]>([]);
    const [brought, setBrought] = useState(false);
    const [description, setDescription] = useState('');
    const [quantity, setQuantity] = useState(1);
    const [route, setRoute] = useState(isMed ? routes[0] : '');
    const [isLoading, setIsLoading] = useState(false);

    const items = useMemo(() => {
        const q = query.trim().toLowerCase();
        return catalog
            .filter((i) => i.kind === kind)
            .filter(
                (i) =>
                    q === '' || `${i.code} ${i.name}`.toLowerCase().includes(q),
            );
    }, [catalog, kind, query]);
    const isSelected = (id: number) => selected.some((l) => l.item.id === id);
    const toggle = (item: CatalogItem) =>
        setSelected((lines) =>
            lines.some((l) => l.item.id === item.id)
                ? lines.filter((l) => l.item.id !== item.id)
                : [...lines, { item, quantity: 1, route: routes[0] ?? '' }],
        );
    const update = (line: Selection) =>
        setSelected((lines) =>
            lines.map((l) => (l.item.id === line.item.id ? line : l)),
        );
    const total = selected.reduce((t, l) => t + l.item.price * l.quantity, 0);
    const canSubmit = brought ? description.trim() !== '' : selected.length > 0;
    const noun = isMed ? 'medicamento' : 'insumo';

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!canSubmit) return;
        setIsLoading(true);
        router.post(
            url ?? emergenciaRoutes.applications.store.url(emergencyId),
            brought
                ? {
                      kind,
                      quantity,
                      route,
                      brought_by_patient: true,
                      description: description.trim(),
                  }
                : {
                      kind,
                      items: selected.map((l) => ({
                          inventory_item_id: l.item.id,
                          quantity: l.quantity,
                          ...(isMed ? { route: l.route } : {}),
                      })),
                  },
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
            title={isMed ? 'Aplicar medicamentos' : 'Registrar insumos'}
            description={
                isMed
                    ? 'Marca uno o varios. Del almacén se descuentan y se cargan a la cuenta.'
                    : 'Algodón, alcohol, gasa… Marca uno o varios: se descuentan del almacén y se cargan a la cuenta.'
            }
            submitLabel={submitLabel(isMed, brought ? 1 : selected.length)}
            onSubmit={submit}
            isLoading={isLoading}
            submitDisabled={!canSubmit}
            maxWidth="sm:max-w-xl"
        >
            <div className="flex flex-col gap-4">
                {errors.emergency && (
                    <p className="text-xs text-error" role="alert">
                        {errors.emergency}
                    </p>
                )}
                {isMed && (
                    <label className="flex cursor-pointer items-center gap-2 text-[14px]">
                        <input
                            type="checkbox"
                            checked={brought}
                            onChange={(e) => setBrought(e.target.checked)}
                        />
                        Lo trajo el paciente (no se cobra ni sale del almacén)
                    </label>
                )}
                {brought ? (
                    <FormField
                        name="description"
                        label="Medicamento"
                        placeholder="Ej.: Salbutamol inhalador"
                        value={description}
                        onChange={(e) => setDescription(e.target.value)}
                        error={errors.description}
                        required
                    />
                ) : (
                    <div className="flex flex-col gap-2">
                        <label className="flex h-9 items-center gap-2 rounded-[10px] border border-input-border px-3 focus-within:border-primary">
                            <Search className="h-4 w-4 text-muted" />
                            <input
                                aria-label="Buscar en almacén"
                                placeholder="Buscar en almacén…"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                className="w-full border-0 bg-transparent outline-none"
                            />
                        </label>
                        <div
                            role="group"
                            aria-label="Artículos del almacén"
                            className="max-h-[220px] overflow-y-auto rounded-[10px] border border-card-border"
                        >
                            {items.length === 0 && (
                                <p className="m-0 p-3 text-center text-[13px] text-muted">
                                    No hay artículos activos que coincidan.
                                </p>
                            )}
                            {items.map((i) => (
                                <button
                                    key={i.id}
                                    type="button"
                                    role="checkbox"
                                    aria-checked={isSelected(i.id)}
                                    onClick={() => toggle(i)}
                                    className={cn(
                                        'flex w-full cursor-pointer items-center gap-3 border-b border-divider px-3 py-2 text-left last:border-b-0',
                                        isSelected(i.id)
                                            ? 'bg-accent-bg'
                                            : 'bg-white hover:bg-list-row-bg',
                                    )}
                                >
                                    <span
                                        aria-hidden
                                        className={cn(
                                            'flex h-4 w-4 shrink-0 items-center justify-center rounded border',
                                            isSelected(i.id)
                                                ? 'border-primary bg-primary text-white'
                                                : 'border-input-border bg-white',
                                        )}
                                    >
                                        {isSelected(i.id) && (
                                            <Check className="h-3 w-3" />
                                        )}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium text-text-heading">
                                            {i.name}
                                        </span>
                                        <span className="text-[12px] text-muted">
                                            {[
                                                i.presentation,
                                                `Existencia: ${i.stock}`,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </span>
                                    <span className="font-semibold tabular-nums">
                                        {formatMoney(i.price)}
                                    </span>
                                </button>
                            ))}
                        </div>
                        {itemErrors.map((message) => (
                            <span key={message} className="text-xs text-error">
                                {message}
                            </span>
                        ))}
                        {selected.length > 0 && (
                            <div className="flex flex-col gap-2">
                                <span className="text-[14px] font-medium text-text-heading">
                                    {selected.length} {noun}
                                    {selected.length === 1
                                        ? ' seleccionado'
                                        : 's seleccionados'}
                                </span>
                                <ul className="m-0 list-none rounded-[10px] border border-card-border p-0">
                                    {selected.map((line) => (
                                        <SelectedApplication
                                            key={line.item.id}
                                            line={line}
                                            routes={isMed ? routes : []}
                                            onChange={update}
                                            onRemove={() => toggle(line.item)}
                                        />
                                    ))}
                                </ul>
                                <p className="m-0 rounded-[10px] bg-accent-bg px-3 py-2 text-[13px] text-accent-fg">
                                    Cargo a la cuenta:{' '}
                                    <strong>{formatMoney(total)}</strong>.
                                </p>
                            </div>
                        )}
                    </div>
                )}
                {brought && (
                    <BroughtFields
                        quantity={quantity}
                        onQuantity={setQuantity}
                        route={route}
                        onRoute={setRoute}
                        routes={routes}
                    />
                )}
            </div>
        </FormDialog>
    );
}

const submitLabel = (isMed: boolean, count: number) => {
    if (!isMed)
        return count > 1 ? `Registrar ${count} insumos` : 'Registrar insumo';

    return count > 1
        ? `Registrar ${count} aplicaciones`
        : 'Registrar aplicación';
};

/** Quantity and route of the medicine brought by the patient */
function BroughtFields({
    quantity,
    onQuantity,
    route,
    onRoute,
    routes,
}: {
    quantity: number;
    onQuantity: (q: number) => void;
    route: string;
    onRoute: (r: string) => void;
    routes: string[];
}) {
    return (
        <div className="flex flex-wrap items-end gap-4">
            <div className="flex flex-col gap-1">
                <span className="text-[14px] font-medium text-text-heading">
                    Cantidad
                </span>
                <div className="flex h-9 items-center rounded-[10px] border border-input-border">
                    <button
                        type="button"
                        aria-label="Menos"
                        onClick={() => onQuantity(Math.max(1, quantity - 1))}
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
                        onClick={() => onQuantity(quantity + 1)}
                        className="h-full cursor-pointer px-2 text-text-secondary"
                    >
                        <Plus className="h-4 w-4" />
                    </button>
                </div>
            </div>
            <FormField
                as="select"
                name="route"
                label="Vía"
                value={route}
                onChange={(e) => onRoute(e.target.value)}
                className="w-[160px]"
            >
                {routes.map((r) => (
                    <option key={r} value={r}>
                        {r}
                    </option>
                ))}
            </FormField>
        </div>
    );
}
