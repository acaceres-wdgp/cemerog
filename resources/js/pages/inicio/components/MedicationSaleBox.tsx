import React, { FormEvent, useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Pill, Search, X } from 'lucide-react';
import ReceiptReadyBanner from '@/components/caja/ReceiptReadyBanner';
import { formatMoney, parseMoney } from '@/lib/money';
import { caja } from '@/routes';

type Product = {
    id: number;
    code: string;
    name: string;
    presentation: string | null;
    price: number;
    stock: number;
    expires_on: string | null;
};
type Line = Product & { quantity: string };
type Method = 'efectivo' | 'tarjeta' | 'transferencia';

const field =
    'h-9 rounded-lg border border-input-border bg-white px-3 text-[13px] outline-none focus:border-primary';
const input = `${field} w-full`;
const label = 'mb-1 block text-[12.5px] font-medium text-text-secondary';

/**
 * Venta de medicamentos at the counter: search, quantities, total, and it is
 * charged right away in the user's own open cash shift (ADR-037).
 */
export default function MedicationSaleBox({
    shiftOpen,
}: {
    shiftOpen: boolean;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Product[]>([]);
    const [lines, setLines] = useState<Line[]>([]);
    const [buyer, setBuyer] = useState('');
    const [method, setMethod] = useState<Method>('efectivo');
    const [received, setReceived] = useState('');
    const [reference, setReference] = useState('');
    const [isLoading, setIsLoading] = useState(false);

    useEffect(() => {
        if (query.trim().length < 2) {
            setResults([]);
            return;
        }
        const t = setTimeout(async () => {
            try {
                const res = await fetch(
                    `/farmacia/productos?q=${encodeURIComponent(query.trim())}`,
                );
                setResults(res.ok ? await res.json() : []);
            } catch {
                setResults([]);
            }
        }, 300);
        return () => clearTimeout(t);
    }, [query]);

    const add = (p: Product) => {
        setLines((ls) =>
            ls.some((l) => l.id === p.id)
                ? ls.map((l) =>
                      l.id === p.id
                          ? { ...l, quantity: String(Number(l.quantity) + 1) }
                          : l,
                  )
                : [...ls, { ...p, quantity: '1' }],
        );
        setQuery('');
        setResults([]);
    };
    const qty = (l: Line) => Math.floor(Number(l.quantity)) || 0;
    const total = lines.reduce((sum, l) => sum + l.price * qty(l), 0);
    const cash = parseMoney(received);
    const valid =
        lines.length > 0 &&
        lines.every((l) => qty(l) >= 1 && qty(l) <= l.stock) &&
        (method !== 'transferencia' || reference.trim() !== '') &&
        (method !== 'efectivo' || received.trim() === '' || cash >= total);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setIsLoading(true);
        router.post(
            '/farmacia/ventas',
            {
                buyer: buyer.trim() || null,
                items: lines.map((l) => ({ id: l.id, quantity: qty(l) })),
                payments: [
                    {
                        method,
                        amount: total,
                        cash_received:
                            method === 'efectivo' && received.trim() !== ''
                                ? cash
                                : null,
                        reference:
                            method === 'transferencia'
                                ? reference.trim()
                                : null,
                    },
                ],
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setLines([]);
                    setBuyer('');
                    setReceived('');
                    setReference('');
                },
                onFinish: () => setIsLoading(false),
            },
        );
    };

    return (
        <section
            aria-label="Venta de medicamentos"
            className="min-w-0 flex-[1_1_380px] overflow-hidden rounded-[14px] border border-card-border bg-white"
        >
            <div className="flex items-center gap-2 border-b border-divider px-5 py-[14px]">
                <Pill className="h-4 w-4 text-primary" />
                <span className="font-serif text-[16px] font-semibold text-text-heading">
                    Venta de medicamentos
                </span>
            </div>
            {!shiftOpen ? (
                <p className="m-0 px-5 py-6 text-[13px] text-text-secondary">
                    Abre tu turno de caja en{' '}
                    <Link
                        href={caja.url()}
                        className="font-medium text-primary"
                    >
                        Facturación
                    </Link>{' '}
                    para vender: se cobra en el momento.
                </p>
            ) : (
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-3 px-5 py-4"
                >
                    <ReceiptReadyBanner />
                    <div className="relative">
                        <label className="flex h-9 items-center gap-2 rounded-lg border border-input-border bg-white px-3 focus-within:border-primary">
                            <Search className="h-4 w-4 text-muted" />
                            <input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Buscar por nombre o código…"
                                aria-label="Buscar medicamento"
                                className="w-full border-0 bg-transparent text-[13px] outline-none"
                            />
                        </label>
                        {results.length > 0 && (
                            <div className="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-card-border bg-white shadow-lg">
                                {results.map((p) => (
                                    <button
                                        key={p.id}
                                        type="button"
                                        onClick={() => add(p)}
                                        className="flex w-full cursor-pointer items-center justify-between gap-3 px-3 py-2 text-left text-[13px] hover:bg-app-bg"
                                    >
                                        <span>
                                            <span className="font-medium text-text-heading">
                                                {p.name}
                                            </span>
                                            <span className="block text-[12px] text-muted">
                                                {[
                                                    p.code,
                                                    p.presentation,
                                                    `${p.stock} disponibles`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </span>
                                        </span>
                                        <span className="tabular-nums">
                                            {formatMoney(p.price)}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    {lines.length === 0 ? (
                        <p className="m-0 py-3 text-center text-[13px] text-muted">
                            Busca un medicamento para agregarlo.
                        </p>
                    ) : (
                        <ul className="m-0 flex list-none flex-col gap-2 p-0">
                            {lines.map((l) => (
                                <li
                                    key={l.id}
                                    className="flex flex-wrap items-center gap-2 text-[13px]"
                                >
                                    <span className="min-w-0 flex-1 truncate font-medium text-text-heading">
                                        {l.name}
                                    </span>
                                    <input
                                        type="number"
                                        min={1}
                                        max={l.stock}
                                        value={l.quantity}
                                        aria-label={`Cantidad de ${l.name}`}
                                        onChange={(e) =>
                                            setLines((ls) =>
                                                ls.map((x) =>
                                                    x.id === l.id
                                                        ? {
                                                              ...x,
                                                              quantity:
                                                                  e.target
                                                                      .value,
                                                          }
                                                        : x,
                                                ),
                                            )
                                        }
                                        className={`${field} w-20`}
                                    />
                                    <span className="w-24 text-right tabular-nums">
                                        {formatMoney(l.price * qty(l))}
                                    </span>
                                    <button
                                        type="button"
                                        aria-label={`Quitar ${l.name}`}
                                        onClick={() =>
                                            setLines((ls) =>
                                                ls.filter((x) => x.id !== l.id),
                                            )
                                        }
                                        className="rounded-md p-1 text-muted hover:text-error"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                    {qty(l) > l.stock && (
                                        <span className="w-full text-[12px] text-error">
                                            Solo hay {l.stock}.
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <label htmlFor="sale-buyer" className={label}>
                                Comprador (opcional)
                            </label>
                            <input
                                id="sale-buyer"
                                value={buyer}
                                maxLength={100}
                                placeholder="Venta de mostrador"
                                onChange={(e) => setBuyer(e.target.value)}
                                className={input}
                            />
                        </div>
                        <div>
                            <label htmlFor="sale-method" className={label}>
                                Forma de pago
                            </label>
                            <select
                                id="sale-method"
                                value={method}
                                onChange={(e) =>
                                    setMethod(e.target.value as Method)
                                }
                                className={`${input} cursor-pointer`}
                            >
                                <option value="efectivo">Efectivo</option>
                                <option value="tarjeta">Tarjeta</option>
                                <option value="transferencia">
                                    Transferencia
                                </option>
                            </select>
                        </div>
                        {method === 'efectivo' && (
                            <div>
                                <label
                                    htmlFor="sale-received"
                                    className={label}
                                >
                                    Recibido
                                </label>
                                <input
                                    id="sale-received"
                                    inputMode="decimal"
                                    placeholder="0.00"
                                    value={received}
                                    onChange={(e) =>
                                        setReceived(e.target.value)
                                    }
                                    className={input}
                                />
                            </div>
                        )}
                        {method === 'transferencia' && (
                            <div>
                                <label
                                    htmlFor="sale-reference"
                                    className={label}
                                >
                                    Referencia
                                </label>
                                <input
                                    id="sale-reference"
                                    value={reference}
                                    maxLength={60}
                                    onChange={(e) =>
                                        setReference(e.target.value)
                                    }
                                    className={input}
                                />
                            </div>
                        )}
                    </div>

                    <div className="flex items-center justify-between border-t border-divider pt-3 text-[13px]">
                        <div>
                            <span className="text-text-secondary">Total</span>{' '}
                            <strong className="font-serif text-[18px] text-text-heading tabular-nums">
                                {formatMoney(total)}
                            </strong>
                            {method === 'efectivo' && cash > total && (
                                <span className="block text-[12px] text-text-secondary">
                                    Devuelta: {formatMoney(cash - total)}
                                </span>
                            )}
                        </div>
                        <button
                            type="submit"
                            disabled={!valid || isLoading}
                            className="inline-flex h-9 cursor-pointer items-center rounded-[10px] bg-primary px-[14px] font-medium text-white hover:bg-primary-hover disabled:cursor-not-allowed disabled:bg-primary-disabled"
                        >
                            Cobrar {formatMoney(total)}
                        </button>
                    </div>
                </form>
            )}
        </section>
    );
}
