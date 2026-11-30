import { Plus, Printer, Trophy, X } from '@phosphor-icons/react';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Alert, Badge, Button, buttonClass, Card, formatPeso, Input, Modal, Select, today } from '../../components/ui';
import { useAction } from '../../lib/useAction';
import { useApi } from '../../lib/useApi';
import { PROCUREMENT_MODE } from './labels';

const MIN_QUOTES = { svp: 3, bidding: 1 };

/**
 * Abstract of Quotations (AOQ) or of Bids: items down, suppliers across, lowest price per item and
 * lowest total highlighted. Quotations come back sorted by total, so the first is the lowest.
 * The Supply Office adds or removes them only while the step is open.
 */
export default function Quotations({ pr, mode, open, canEdit, winnerId, onChanged }) {
    const [adding, setAdding] = useState(false);
    const remove = useAction([]);
    const quotes = pr.quotations;
    const min = MIN_QUOTES[mode];
    const lowestTotalId = quotes[0]?.id;
    const lowestPrice = Object.fromEntries(pr.lines.map((l) => [l.id, Math.min(...quotes.map((q) => Number(q.prices[l.id])))]));

    return (
        <Card
            title={mode === 'bidding' ? 'Abstract of Bids' : 'Abstract of Quotations'}
            actions={
                <>
                    {quotes.length > 0 && (
                        <Link to={`/purchase-requests/${pr.id}/aoq`} className={buttonClass('secondary')}>
                            <Printer size={18} aria-hidden="true" />
                            Print {mode === 'bidding' ? 'AOB' : 'AOQ'}
                        </Link>
                    )}
                    {open && canEdit && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus size={18} aria-hidden="true" />
                            Add {mode === 'bidding' ? 'bid' : 'quotation'}
                        </Button>
                    )}
                </>
            }
        >
            <div className="space-y-3 p-4">
                <div className="flex flex-wrap items-center gap-2 text-sm text-slate-700">
                    <Badge color="blue">{PROCUREMENT_MODE[mode]?.[0]}</Badge>
                    {open ? (
                        <span>
                            {quotes.length} of at least {min} {min === 1 ? 'bid' : 'quotations'}
                            {quotes.length < min ? ' — add more before closing the abstract.' : ' — ready to close the abstract.'}
                        </span>
                    ) : (
                        <span>Closed. The whole PR goes to the lowest complete {mode === 'bidding' ? 'bid' : 'quotation'}.</span>
                    )}
                </div>
                <Alert>{remove.message}</Alert>

                {quotes.length === 0 ? (
                    <p className="rounded-md bg-slate-50 p-4 text-center text-sm text-slate-600 ring-1 ring-slate-200">
                        No {mode === 'bidding' ? 'bids' : 'quotations'} yet.{canEdit && open ? ' Add each supplier’s prices as they come in.' : ''}
                    </p>
                ) : (
                    <div className="-mx-4 overflow-x-auto px-4 focus-visible:outline-2 focus-visible:outline-brand" tabIndex={0} role="region" aria-label="Quotations by supplier">
                        <table className="min-w-full border-separate border-spacing-0 text-left text-sm">
                            <thead className="text-xs text-slate-500 uppercase">
                                <tr>
                                    <th scope="col" className="sticky left-0 z-10 min-w-48 border-b border-slate-200 bg-white/90 px-3 py-2 font-medium backdrop-blur">
                                        Item
                                    </th>
                                    {quotes.map((q) => (
                                        <th key={q.id} scope="col" className="min-w-40 border-b border-slate-200 px-3 py-2 text-right font-medium normal-case">
                                            <span className="flex items-start justify-end gap-1 text-sm text-slate-900">
                                                {q.supplier.name}
                                                {open && canEdit && (
                                                    <button
                                                        type="button"
                                                        aria-label={`Remove ${q.supplier.name}'s quotation`}
                                                        disabled={remove.busy}
                                                        onClick={() => remove.run(`/purchase-requests/${pr.id}/quotations/${q.id}`, null, onChanged, 'delete')}
                                                        className="-m-1 inline-flex size-7 shrink-0 cursor-pointer items-center justify-center rounded text-slate-400 hover:bg-red-50 hover:text-red-700 focus-visible:outline-2 focus-visible:outline-brand"
                                                    >
                                                        <X size={14} aria-hidden="true" />
                                                    </button>
                                                )}
                                            </span>
                                            <span className="block text-xs font-normal text-slate-500">Quoted {q.quoted_on}</span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {pr.lines.map((l) => (
                                    <tr key={l.id}>
                                        <th scope="row" className="sticky left-0 z-10 border-b border-slate-100 bg-white/90 px-3 py-2 font-normal backdrop-blur">
                                            <span className="line-clamp-2 text-slate-900">{l.description}</span>
                                            <span className="text-xs text-slate-500">
                                                {l.quantity} {l.unit} · ABC {formatPeso(l.unit_cost)} each
                                            </span>
                                        </th>
                                        {quotes.map((q) => {
                                            const price = Number(q.prices[l.id]);
                                            const best = quotes.length > 1 && price === lowestPrice[l.id];
                                            const over = price > Number(l.unit_cost);
                                            return (
                                                <td key={q.id} className={`border-b border-slate-100 px-3 py-2 text-right tabular-nums ${best ? 'bg-emerald-50/80' : ''}`}>
                                                    <span className={best ? 'font-semibold text-emerald-800' : 'text-slate-900'}>{formatPeso(price)}</span>
                                                    {best && <span className="sr-only"> (lowest for this item)</span>}
                                                    <span className="block text-xs text-slate-500">{formatPeso(price * l.quantity)}</span>
                                                    {over && <span className="block text-xs font-medium text-red-700">Above ABC</span>}
                                                </td>
                                            );
                                        })}
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th scope="row" className="sticky left-0 z-10 bg-white/90 px-3 py-3 text-right font-medium backdrop-blur">
                                        Total
                                    </th>
                                    {quotes.map((q) => {
                                        const lowest = q.id === lowestTotalId;
                                        const winner = q.id === winnerId;
                                        return (
                                            <td key={q.id} className="px-3 py-3 text-right">
                                                <span className={`inline-flex flex-col items-end rounded-lg px-2 py-1 tabular-nums ${lowest ? 'bg-gold/20 ring-2 ring-gold' : ''}`}>
                                                    <span className="font-semibold text-slate-900">{formatPeso(q.total)}</span>
                                                    {(lowest || winner) && (
                                                        <span className="inline-flex items-center gap-1 text-xs font-medium text-brand">
                                                            <Trophy size={12} weight="fill" aria-hidden="true" />
                                                            {winner ? 'Recommended' : 'Lowest'}
                                                        </span>
                                                    )}
                                                </span>
                                            </td>
                                        );
                                    })}
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                )}
            </div>

            <Modal open={adding} title={`Add ${mode === 'bidding' ? 'bid' : 'quotation'}`} onClose={() => setAdding(false)} wide>
                {adding && (
                    <QuotationForm
                        pr={pr}
                        taken={quotes.map((q) => q.supplier_id)}
                        onDone={() => {
                            setAdding(false);
                            onChanged();
                        }}
                    />
                )}
            </Modal>
        </Card>
    );
}

/** One supplier's unit price for every item; the total updates as prices are typed. */
function QuotationForm({ pr, taken, onDone }) {
    const { data } = useApi('/suppliers');
    const suppliers = (data?.data ?? []).filter((s) => !taken.includes(s.id));
    const [supplierId, setSupplierId] = useState('');
    const [quotedOn, setQuotedOn] = useState(today());
    const [prices, setPrices] = useState(() => Object.fromEntries(pr.lines.map((l) => [l.id, ''])));
    const fields = ['supplier_id', 'quoted_on', 'prices', ...pr.lines.map((l) => `prices.${l.id}`)];
    const { errors, message, busy, formRef, run } = useAction(fields);
    const total = pr.lines.reduce((sum, l) => sum + l.quantity * (Number(prices[l.id]) || 0), 0);
    const complete = pr.lines.every((l) => prices[l.id] !== '');

    function submit(e) {
        e.preventDefault();
        run(`/purchase-requests/${pr.id}/quotations`, { supplier_id: Number(supplierId), quoted_on: quotedOn, prices: Object.fromEntries(Object.entries(prices).map(([id, p]) => [id, Number(p)])) }, onDone);
    }

    return (
        <form ref={formRef} onSubmit={submit} className="space-y-4" noValidate>
            <Alert>{message}</Alert>
            <div className="grid gap-3 sm:grid-cols-2">
                <Select label="Supplier" name="supplier_id" required value={supplierId} onChange={(e) => setSupplierId(e.target.value)} error={errors.supplier_id} hint={data && suppliers.length === 0 ? 'Every supplier has quoted. Add one under Suppliers.' : undefined}>
                    <option value="">Choose a supplier</option>
                    {suppliers.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.name}
                        </option>
                    ))}
                </Select>
                <Input label="Date quoted" name="quoted_on" type="date" max={today()} required value={quotedOn} onChange={(e) => setQuotedOn(e.target.value)} error={errors.quoted_on} />
            </div>
            {errors.prices && <p className="text-sm text-red-700">{errors.prices}</p>}
            <ol className="space-y-3">
                {pr.lines.map((l) => (
                    <li key={l.id} className="grid gap-2 sm:grid-cols-[1fr_11rem] sm:items-end">
                        <p className="text-sm text-slate-900">
                            {l.description}
                            <span className="block text-xs text-slate-500">
                                {l.quantity} {l.unit} · budget {formatPeso(l.unit_cost)} each
                            </span>
                        </p>
                        <Input
                            label="Unit price"
                            name={`prices.${l.id}`}
                            type="number"
                            inputMode="decimal"
                            min="0"
                            step="0.01"
                            prefix="₱"
                            required
                            value={prices[l.id]}
                            onChange={(e) => setPrices({ ...prices, [l.id]: e.target.value })}
                            error={errors[`prices.${l.id}`]}
                        />
                    </li>
                ))}
            </ol>
            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3">
                <p className="text-sm text-slate-700">
                    Total <span className="font-semibold tabular-nums text-slate-900">{formatPeso(total)}</span>
                </p>
                <Button type="submit" disabled={busy || !supplierId || !complete}>
                    {busy ? 'Saving…' : 'Save quotation'}
                </Button>
            </div>
        </form>
    );
}
