import React from 'react';
import { formatMoney } from '@/lib/money';
import type { GastosProps } from '../types';

const MONTHS = [
    'Ene.',
    'Feb.',
    'Mar.',
    'Abr.',
    'May.',
    'Jun.',
    'Jul.',
    'Ago.',
    'Sep.',
    'Oct.',
    'Nov.',
    'Dic.',
];

/** «2026-12» → «Dic. 2026» */
const monthLabel = (month: string) =>
    `${MONTHS[Number(month.slice(5, 7)) - 1]} ${month.slice(0, 4)}`;

/** How much went to each category, month by month (voided ones do not count) */
export default function SummaryTable({
    summary,
}: {
    summary: GastosProps['summary'];
}) {
    const cell = 'px-4 py-3 text-right whitespace-nowrap tabular-nums';

    return (
        <div className="overflow-x-auto rounded-[14px] border border-card-border bg-white">
            <table
                aria-label="Gastos por categoría"
                className="w-full border-collapse text-[13.5px]"
            >
                <thead>
                    <tr className="border-b border-card-border bg-app-bg text-left text-[11.5px] tracking-wide text-text-secondary uppercase">
                        <th className="px-4 py-3 font-semibold">Categoría</th>
                        {summary.months.map((m) => (
                            <th
                                key={m}
                                className="px-4 py-3 text-right font-semibold"
                            >
                                {monthLabel(m)}
                            </th>
                        ))}
                        <th className="px-4 py-3 text-right font-semibold">
                            Total
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {summary.rows.length === 0 && (
                        <tr>
                            <td
                                colSpan={summary.months.length + 2}
                                className="px-4 py-10 text-center text-muted"
                            >
                                No hay gastos en este periodo.
                            </td>
                        </tr>
                    )}
                    {summary.rows.map((r) => (
                        <tr
                            key={r.category}
                            className="border-b border-divider"
                        >
                            <td className="px-4 py-3 text-text-heading">
                                {r.category}
                            </td>
                            {summary.months.map((m) => (
                                <td
                                    key={m}
                                    className={`${cell} ${r.by_month[m] ? '' : 'text-muted'}`}
                                >
                                    {r.by_month[m]
                                        ? formatMoney(r.by_month[m])
                                        : '—'}
                                </td>
                            ))}
                            <td className={`${cell} font-semibold`}>
                                {formatMoney(r.total)}
                            </td>
                        </tr>
                    ))}
                    <tr className="bg-app-bg font-semibold text-text-heading">
                        <td className="px-4 py-3">Total</td>
                        {summary.months.map((m) => (
                            <td key={m} className={cell}>
                                {formatMoney(summary.by_month[m] ?? 0)}
                            </td>
                        ))}
                        <td className={cell}>{formatMoney(summary.total)}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    );
}
