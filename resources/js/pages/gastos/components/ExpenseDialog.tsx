import React, { FormEvent, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import FormDialog from '@/components/cemerog/FormDialog';
import FormField from '@/components/cemerog/FormField';
import { formatMoney, parseMoney } from '@/lib/money';
import type { ExpenseRow, GastosProps, PaymentMethod } from '../types';

/**
 * Nuevo gasto. Caja pays cash from its open shift, today; the
 * administrator also pays by transfer, cheque or card, any past day.
 * With `editing`, fixes what was written; the payment method stays, and
 * the amount and date change only when `amount_editable`.
 */
export default function ExpenseDialog({
    open,
    onOpenChange,
    categories,
    suppliers,
    methods,
    canManage,
    cash,
    today,
    editing = null,
}: {
    editing?: ExpenseRow | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    canManage: boolean;
} & Pick<
    GastosProps,
    'categories' | 'suppliers' | 'methods' | 'cash' | 'today'
>) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const empty = editing
        ? {
              spent_on: editing.spent_on,
              expense_category_id: String(editing.category_id),
              description: editing.description,
              amount: (editing.amount / 100).toFixed(2),
              payment_method: editing.payment_method,
              supplier_id:
                  editing.supplier_id !== null
                      ? String(editing.supplier_id)
                      : '',
              payee: editing.supplier_id === null ? (editing.payee ?? '') : '',
              reference: editing.reference ?? '',
              note: editing.note ?? '',
          }
        : {
              spent_on: today,
              expense_category_id: '',
              description: '',
              amount: '',
              payment_method: (cash
                  ? 'efectivo'
                  : 'transferencia') as PaymentMethod,
              supplier_id: '',
              payee: '',
              reference: '',
              note: '',
          };
    const [form, setForm] = useState(empty);
    const [isLoading, setIsLoading] = useState(false);
    const set = (patch: Partial<typeof form>) =>
        setForm((f) => ({ ...f, ...patch }));
    const isCash = form.payment_method === 'efectivo';
    const amountLocked = editing !== null && !editing.amount_editable;
    const showDate = editing ? editing.amount_editable : canManage && !isCash;

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        setIsLoading(true);
        const supplier =
            form.supplier_id !== '' ? Number(form.supplier_id) : null;
        const data = {
            spent_on: isCash ? null : form.spent_on,
            expense_category_id:
                form.expense_category_id !== ''
                    ? Number(form.expense_category_id)
                    : null,
            description: form.description.trim(),
            amount: parseMoney(form.amount),
            payment_method: form.payment_method,
            supplier_id: supplier,
            payee: supplier === null ? form.payee.trim() || null : null,
            reference: form.reference.trim() || null,
            note: form.note.trim() || null,
        };
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setForm(empty);
                onOpenChange(false);
            },
            onFinish: () => setIsLoading(false),
        };
        if (editing) {
            router.put(`/gastos/${editing.id}`, data, options);
        } else {
            router.post('/gastos', data, options);
        }
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={editing ? 'Editar gasto' : 'Nuevo gasto'}
            description={
                editing
                    ? `${methods[editing.payment_method]}. Para cambiar la forma de pago, anúlalo y regístralo de nuevo.`
                    : canManage
                      ? 'Lo que pagó la clínica. Si se paga con efectivo de caja, sale del turno abierto.'
                      : 'Efectivo que sale de tu caja para pagar un gasto.'
            }
            submitLabel={editing ? 'Guardar cambios' : 'Registrar gasto'}
            onSubmit={submit}
            isLoading={isLoading}
            maxWidth="sm:max-w-xl"
        >
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                {canManage && !editing && (
                    <FormField
                        as="select"
                        name="payment_method"
                        label="Forma de pago"
                        value={form.payment_method}
                        error={errors.payment_method}
                        onChange={(e) =>
                            set({
                                payment_method: e.target.value as PaymentMethod,
                            })
                        }
                        required
                    >
                        {(Object.keys(methods) as PaymentMethod[]).map((m) => (
                            <option
                                key={m}
                                value={m}
                                disabled={m === 'efectivo' && cash === null}
                            >
                                {methods[m]}
                                {m === 'efectivo' && cash === null
                                    ? ' (sin turno abierto)'
                                    : ''}
                            </option>
                        ))}
                    </FormField>
                )}
                {showDate && (
                    <FormField
                        name="spent_on"
                        label="Fecha"
                        type="date"
                        max={today}
                        value={form.spent_on}
                        error={errors.spent_on}
                        onChange={(e) => set({ spent_on: e.target.value })}
                        required
                    />
                )}
                {isCash && !editing && (
                    <p className="m-0 self-end rounded-lg bg-accent-bg px-3 py-2 text-[13px] text-text-secondary sm:col-span-2">
                        Disponible en caja: {formatMoney(cash?.available ?? 0)}
                        {!canManage && errors.payment_method && (
                            <span className="block text-error">
                                {errors.payment_method}
                            </span>
                        )}
                    </p>
                )}
                <FormField
                    as="select"
                    name="expense_category_id"
                    label="Categoría"
                    value={form.expense_category_id}
                    error={errors.expense_category_id}
                    onChange={(e) =>
                        set({ expense_category_id: e.target.value })
                    }
                    required
                >
                    <option value="">Elegir…</option>
                    {categories.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                        </option>
                    ))}
                </FormField>
                <FormField
                    name="amount"
                    label="Monto (RD$)"
                    inputMode="decimal"
                    placeholder="0.00"
                    value={form.amount}
                    error={errors.amount}
                    onChange={(e) => set({ amount: e.target.value })}
                    disabled={amountLocked}
                    required
                />
                <FormField
                    name="description"
                    label="Descripción"
                    placeholder="Ej.: Factura de luz de diciembre"
                    value={form.description}
                    error={errors.description}
                    onChange={(e) => set({ description: e.target.value })}
                    className="sm:col-span-2"
                    required
                />
                {canManage && (
                    <FormField
                        as="select"
                        name="supplier_id"
                        label="Suplidor"
                        value={form.supplier_id}
                        error={errors.supplier_id}
                        onChange={(e) => set({ supplier_id: e.target.value })}
                    >
                        <option value="">Ninguno (escribir nombre)</option>
                        {suppliers.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </FormField>
                )}
                {form.supplier_id === '' && (
                    <FormField
                        name="payee"
                        label="Pagado a"
                        placeholder="Ej.: Juan Pérez, plomero"
                        value={form.payee}
                        error={errors.payee}
                        onChange={(e) => set({ payee: e.target.value })}
                    />
                )}
                <FormField
                    name="reference"
                    label="Referencia"
                    placeholder="Nº de factura, cheque o transferencia"
                    value={form.reference}
                    error={errors.reference}
                    onChange={(e) => set({ reference: e.target.value })}
                />
                <FormField
                    as="textarea"
                    name="note"
                    label="Nota"
                    rows={2}
                    value={form.note}
                    error={errors.note}
                    onChange={(e) => set({ note: e.target.value })}
                    className="sm:col-span-2"
                />
            </div>
        </FormDialog>
    );
}
