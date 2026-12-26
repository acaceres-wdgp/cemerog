import { Minus, Plus, X } from 'lucide-react';
import type { CatalogItem } from '../../types';

export type Selection = { item: CatalogItem; quantity: number; route: string };

/** One selected item of the warehouse: its quantity and (medicines) route */
export default function SelectedApplication({
    line,
    routes,
    onChange,
    onRemove,
}: {
    line: Selection;
    /** Empty for supplies (they have no route) */
    routes: string[];
    onChange: (line: Selection) => void;
    onRemove: () => void;
}) {
    const { item, quantity, route } = line;
    const left = item.stock - quantity;

    return (
        <li className="flex flex-wrap items-center gap-3 border-b border-divider px-3 py-2 last:border-b-0">
            <span className="min-w-0 flex-1">
                <span className="block font-medium text-text-heading">
                    {item.name}
                </span>
                <span
                    className={
                        left < 0
                            ? 'text-[12px] text-error'
                            : 'text-[12px] text-muted'
                    }
                >
                    {left < 0
                        ? `Solo hay ${item.stock} en almacén`
                        : `Quedan ${left}`}
                </span>
            </span>
            <span className="flex h-9 items-center rounded-[10px] border border-input-border">
                <button
                    type="button"
                    aria-label={`Menos: ${item.name}`}
                    onClick={() =>
                        onChange({
                            ...line,
                            quantity: Math.max(1, quantity - 1),
                        })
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
                    aria-label={`Más: ${item.name}`}
                    onClick={() =>
                        onChange({ ...line, quantity: quantity + 1 })
                    }
                    className="h-full cursor-pointer px-2 text-text-secondary"
                >
                    <Plus className="h-4 w-4" />
                </button>
            </span>
            {routes.length > 0 && (
                <select
                    aria-label={`Vía de ${item.name}`}
                    value={route}
                    onChange={(e) =>
                        onChange({ ...line, route: e.target.value })
                    }
                    className="h-9 w-[110px] rounded-[10px] border border-input-border bg-white px-2"
                >
                    {routes.map((r) => (
                        <option key={r} value={r}>
                            {r}
                        </option>
                    ))}
                </select>
            )}
            <button
                type="button"
                aria-label={`Quitar ${item.name}`}
                onClick={onRemove}
                className="cursor-pointer p-1 text-muted hover:text-error"
            >
                <X className="h-4 w-4" />
            </button>
        </li>
    );
}
