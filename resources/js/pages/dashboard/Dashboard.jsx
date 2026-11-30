import { ArrowUUpLeft, ClipboardText, HandArrowUp, ListMagnifyingGlass, MagnifyingGlass, ShoppingCart, UserPlus, Warning, XCircle } from '@phosphor-icons/react';
import { Link } from 'react-router-dom';
import { Alert, EmptyState, formatDateTime, MovementBadge, Spinner } from '../../components/ui';
import { useApi } from '../../lib/useApi';

// Each card opens the list that holds the work, already filtered.
const CARDS = [
    ['pending_requests', 'Requests to review', '/requests?status=pending', ClipboardText],
    ['to_issue', 'Approved, waiting to be issued', '/requests?status=approved', HandArrowUp],
    ['pending_turnovers', 'Turnovers to receive', '/turnovers?status=pending', ArrowUUpLeft],
    ['low_stock', 'Low stock items', '/stocks?status=low_stock', Warning],
    ['out_of_stock', 'Out of stock items', '/stocks?status=out_of_stock', XCircle],
    ['pending_accounts', 'Accounts waiting for approval', '/accounts?status=pending', UserPlus],
    ['open_inspections', 'Pre-inspections to schedule or report', '/inspections?status=open', MagnifyingGlass],
    ['pending_inquiries', 'Availability inquiries to answer', '/inquiries?status=pending', ListMagnifyingGlass],
    ['prs_to_act', 'Purchase requests waiting for you', '/purchase-requests', ShoppingCart],
];

// Chart series: brand hues stepped to pass the palette check (base maroon is too dark, base gold too light for bars).
const SERIES = [
    ['in', 'Stock in', '#c9970c'],
    ['out', 'Issued', '#a52a2a'],
];

// Same limit as `php artisan spmu:waiting`, which reminds admins at 7:00 AM.
const LATE_DAYS = 3;

// Dashboard panel: rounded white card with a soft shadow.
const PANEL = 'glass rounded-[20px] p-5';
const TH = 'pb-2 text-xs font-medium tracking-wide text-slate-400 uppercase';

/** How long the oldest item in a queue has waited. Late ones say so in words, not only in color. */
function Age({ since }) {
    if (!since) return null;
    const days = Math.floor((Date.now() - new Date(since).getTime()) / 86_400_000);
    const late = days >= LATE_DAYS;
    return (
        <span className={`mt-1 block text-xs ${late ? 'font-medium text-red-700' : 'text-slate-500'}`}>
            {late ? 'Overdue · ' : ''}oldest {days === 0 ? 'today' : `${days} ${days === 1 ? 'day' : 'days'}`}
        </span>
    );
}

export default function Dashboard() {
    const { data, error, loading } = useApi('/dashboard', undefined, { live: true });

    if (loading && !data) return <Spinner />;
    if (error) return <Alert>{error}</Alert>;

    return (
        <div className="space-y-5">
            <div>
                <p className="text-sm text-slate-500">Supply Office</p>
                <h1 className="text-3xl font-bold text-slate-900">Main Dashboard</h1>
            </div>

            <ul className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                {CARDS.map(([key, label, to, Icon]) => (
                    <li key={key}>
                        <Link
                            to={to}
                            className={`${PANEL} flex h-full items-center gap-4 transition-shadow duration-150 hover:shadow-lg hover:ring-1 hover:ring-brand/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand`}
                        >
                            <span aria-hidden="true" className="flex size-14 shrink-0 items-center justify-center rounded-full bg-brand/10 text-brand">
                                <Icon size={28} weight="duotone" />
                            </span>
                            <span className="min-w-0">
                                <span className="block text-sm text-slate-500">{label}</span>
                                <span className={`block text-2xl font-bold tabular-nums ${data.counts[key] > 0 ? 'text-slate-900' : 'text-slate-400'}`}>{data.counts[key]}</span>
                                <Age since={data.oldest?.[key]} />
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>

            <div className="grid gap-5 lg:grid-cols-2">
                <WeeklyChart days={data.weekly} total={data.counts.items} />

                <section className={PANEL}>
                    <h2 className="mb-4 text-lg font-bold text-slate-900">Low stock</h2>
                    {data.low_stock_items.length === 0 ? (
                        <EmptyState>Every item is above its reorder level.</EmptyState>
                    ) : (
                        <div className="-mx-1 overflow-x-auto px-1">
                            <table className="min-w-full text-left text-sm">
                                <thead className="border-b border-slate-200">
                                    <tr>
                                        <th scope="col" className={TH}>Item</th>
                                        <th scope="col" className={`${TH} text-right`}>On hand</th>
                                        <th scope="col" className={`${TH} text-right`}>Reorder at</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.low_stock_items.map((item) => (
                                        <tr key={item.id}>
                                            <td className="py-2.5 pr-3">
                                                <Link to={`/stocks/${item.id}`} className="inline-flex min-h-11 flex-col justify-center font-semibold text-slate-900 hover:text-brand hover:underline sm:min-h-0">
                                                    {item.name}
                                                    <span className="font-mono text-xs font-normal text-slate-500">{item.stock_no}</span>
                                                </Link>
                                            </td>
                                            <td className={`py-2.5 text-right whitespace-nowrap tabular-nums ${item.quantity === 0 ? 'font-semibold text-red-700' : 'font-semibold text-amber-800'}`}>
                                                {item.quantity === 0 ? 'Out · ' : ''}
                                                {item.quantity} {item.unit}
                                            </td>
                                            <td className="py-2.5 text-right text-slate-500 tabular-nums">{item.reorder_level}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

            <section className={PANEL}>
                <h2 className="mb-4 text-lg font-bold text-slate-900">Recent stock movements</h2>
                {data.recent_movements.length === 0 ? (
                    <EmptyState>No stock movements yet.</EmptyState>
                ) : (
                    <div className="-mx-1 overflow-x-auto px-1">
                        <table className="min-w-full text-left text-sm">
                            <thead className="border-b border-slate-200">
                                <tr>
                                    <th scope="col" className={TH}>Item</th>
                                    <th scope="col" className={TH}>Type</th>
                                    <th scope="col" className={`${TH} text-right`}>Qty</th>
                                    <th scope="col" className={`${TH} hidden sm:table-cell`}>Date</th>
                                    <th scope="col" className={`${TH} hidden md:table-cell`}>Reference</th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.recent_movements.map((m) => (
                                    <tr key={m.id}>
                                        <td className="py-2.5 pr-3">
                                            <Link to={`/stocks/${m.item_id}`} className="inline-flex min-h-11 items-center font-semibold text-slate-900 hover:text-brand hover:underline sm:min-h-0">
                                                {m.item?.name}
                                            </Link>
                                        </td>
                                        <td className="py-2.5 pr-3">
                                            <MovementBadge type={m.type} />
                                        </td>
                                        <td className={`py-2.5 text-right font-semibold tabular-nums ${m.quantity < 0 ? 'text-red-700' : 'text-emerald-700'}`}>
                                            {m.quantity > 0 ? `+${m.quantity}` : m.quantity}
                                        </td>
                                        <td className="hidden py-2.5 pl-4 whitespace-nowrap text-slate-500 sm:table-cell">{formatDateTime(m.created_at)}</td>
                                        <td className="hidden py-2.5 pl-4 text-slate-500 md:table-cell">{m.remarks}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </div>
    );
}

/** Grouped bars: units in and issued per day, last 7 days. Hover a day for its numbers; the legend shows the totals and screen readers get a table. */
function WeeklyChart({ days, total }) {
    const max = Math.max(1, ...days.flatMap((d) => [d.in, d.out]));
    const label = (date) => new Date(`${date}T00:00`).toLocaleDateString('en-PH', { weekday: 'short' });
    const sum = (key) => days.reduce((n, d) => n + d[key], 0);

    return (
        <section className={PANEL}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-lg font-bold text-slate-900">Weekly stock movements</h2>
                    <p className="text-sm text-slate-500">
                        Last 7 days · {total} items on record
                    </p>
                </div>
                <ul className="flex gap-4 text-sm text-slate-600">
                    {SERIES.map(([key, name, color]) => (
                        <li key={key} className="flex items-center gap-1.5">
                            <span aria-hidden="true" className="size-2.5 rounded-full" style={{ background: color }} />
                            {name} <span className="font-semibold text-slate-900 tabular-nums">{sum(key)}</span>
                        </li>
                    ))}
                </ul>
            </div>

            <div aria-hidden="true" className="mt-6 flex h-48 items-end gap-2 border-b border-slate-200">
                {days.map((d) => (
                    <div key={d.date} className="group relative flex h-full flex-1 items-end justify-center gap-0.5">
                        {SERIES.map(([key, , color]) => (
                            <span key={key} className="w-3 rounded-t-[4px] sm:w-4" style={{ height: `${(d[key] / max) * 100}%`, minHeight: d[key] ? 4 : 0, background: color }} />
                        ))}
                        <span className="pointer-events-none absolute bottom-full mb-1 hidden rounded-md bg-slate-900 px-2 py-1 text-xs whitespace-nowrap text-white group-hover:block">
                            {label(d.date)}: +{d.in} in, {d.out} issued
                        </span>
                    </div>
                ))}
            </div>
            <div aria-hidden="true" className="mt-2 flex gap-2 text-center text-xs text-slate-400">
                {days.map((d) => (
                    <span key={d.date} className="flex-1">
                        {label(d.date)}
                    </span>
                ))}
            </div>

            <table className="sr-only">
                <caption>Units per day, last 7 days</caption>
                <thead>
                    <tr>
                        <th scope="col">Day</th>
                        <th scope="col">Stock in</th>
                        <th scope="col">Issued</th>
                    </tr>
                </thead>
                <tbody>
                    {days.map((d) => (
                        <tr key={d.date}>
                            <th scope="row">{d.date}</th>
                            <td>{d.in}</td>
                            <td>{d.out}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </section>
    );
}
