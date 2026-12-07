import { useState } from 'react'
import { router, usePage } from '@inertiajs/react'
import Layout from '../../Components/Layout'
import Modal, { Field } from '../../Components/Modal'
import { peso } from '../../lib'

const TYPES = [['all', 'All'], ['paid', '💵 Cash'], ['utang', '📋 Utang'], ['voided', '🚫 Voided']]

const daysBefore = (date, days) => {
    const day = new Date(`${date}T00:00:00Z`)
    day.setUTCDate(day.getUTCDate() - days)
    return day.toISOString().slice(0, 10)
}

// the owner sees every sale of the store, a tindera only her own sales from today
export default function SalesHistory() {
    const { sales, filter, summary, today, auth, store } = usePage().props
    const isOwner = auth.user.is_owner
    const [search, setSearch] = useState(filter.q)
    const [expanded, setExpanded] = useState(null)
    const [voiding, setVoiding] = useState(null)

    const show = changes => router.get('/sales', { ...filter, q: search, ...changes }, { preserveState: true, preserveScroll: true })
    const ranges = [['Today', today], ['7 days', daysBefore(today, 6)], ['30 days', daysBefore(today, 29)]]

    return (
        <Layout>
            <div className="tt-head">
                <div>
                    <h1>🧾 Sales</h1>
                    <p className="tt-muted">{isOwner ? `${store.emoji} ${store.name}` : 'Your sales today'}</p>
                </div>
            </div>

            <div className="tt-stats">
                <div className="tt-stat"><span>Sales</span><b>{summary.sales}</b></div>
                <div className="tt-stat"><span>Cash</span><b className="tt-gold">{peso(summary.cash)}</b></div>
                <div className="tt-stat"><span>Utang</span><b className="tt-red">{peso(summary.utang)}</b></div>
                {isOwner && <div className="tt-stat"><span>Profit</span><b className={summary.profit < 0 ? 'tt-red' : 'tt-green'}>{peso(summary.profit)}</b></div>}
            </div>

            {isOwner && (
                <div className="tt-filters">
                    {ranges.map(([label, from]) => (
                        <button type="button" key={label} className={filter.from === from && filter.to === today ? 'active' : ''} onClick={() => show({ from, to: today })}>{label}</button>
                    ))}
                    <input type="date" aria-label="From" className="product-input" max={filter.to} value={filter.from} onChange={event => event.target.value && show({ from: event.target.value })} />
                    <input type="date" aria-label="To" className="product-input" min={filter.from} max={today} value={filter.to} onChange={event => event.target.value && show({ to: event.target.value })} />
                </div>
            )}
            <form className="tt-filters" onSubmit={event => { event.preventDefault(); show({}) }}>
                <input type="search" className="product-input" value={search} onChange={event => setSearch(event.target.value)} placeholder="🔍 Receipt number or customer, then Enter" aria-label="Search sales" />
                {TYPES.map(([value, label]) => (
                    <button type="button" key={value} className={filter.type === value ? 'active' : ''} onClick={() => show({ type: value })}>{label}</button>
                ))}
            </form>

            <div className="tt-list">
                {!sales.data.length && <div className="products-empty-state"><div>🧾</div><h3>No sales here</h3></div>}
                {sales.data.map(sale => (
                    <article key={sale.id} className={`tt-card sale ${sale.voided ? 'sale--voided' : ''}`}>
                        <button type="button" className="sale-head" aria-expanded={expanded === sale.id} onClick={() => setExpanded(expanded === sale.id ? null : sale.id)}>
                            <span>
                                <strong>{sale.receipt_no}</strong>
                                <small>{sale.created_at} · {sale.cashier}{sale.customer && ` · ${sale.customer}`}</small>
                            </span>
                            <span className="tt-right">
                                <b className="tt-gold">{peso(sale.total_amount)}</b>
                                <em className={`tt-pill tt-pill--${sale.voided ? 'red' : sale.payment_type === 'utang' ? 'gold' : 'green'}`}>
                                    {sale.voided ? 'Voided' : sale.payment_type === 'utang' ? 'Utang' : 'Cash'}
                                </em>
                            </span>
                        </button>

                        {expanded === sale.id && (
                            <div className="sale-body">
                                {sale.items.map(item => (
                                    <div className="sale-item" key={item.id}>
                                        <span>{item.emoji} {item.name}{item.is_tingi && <em className="pos-unit pos-unit--tingi">tingi</em>}</span>
                                        <small>{item.quantity} × {peso(item.unit_price)}</small>
                                        <b>{peso(item.total)}</b>
                                    </div>
                                ))}
                                <p className="tt-muted">
                                    {sale.payment_type === 'paid' && `Cash ${peso(sale.amount_given)} · Change ${peso(sale.change_amount)}`}
                                    {sale.payment_type === 'utang' && !sale.voided && `Paid so far ${peso(sale.utang_paid)}`}
                                    {sale.profit !== null && !sale.voided && ` · Profit ${peso(sale.profit)}`}
                                </p>
                                {sale.voided && <p className="tt-error">Voided by {sale.voided.by}, {sale.voided.at}: {sale.voided.reason}</p>}
                                {sale.can_void && <button type="button" className="product-secondary-button sale-void" onClick={() => setVoiding(sale)}>🚫 Void this sale</button>}
                            </div>
                        )}
                    </article>
                ))}
            </div>

            {sales.last_page > 1 && (
                <div className="tt-actions">
                    <button type="button" className="product-secondary-button" disabled={!sales.prev_page_url} onClick={() => router.get(sales.prev_page_url)}>← Newer</button>
                    <span className="tt-muted sale-page">Page {sales.current_page} of {sales.last_page}</span>
                    <button type="button" className="product-secondary-button" disabled={!sales.next_page_url} onClick={() => router.get(sales.next_page_url)}>Older →</button>
                </div>
            )}

            {voiding && <VoidModal sale={voiding} onClose={() => setVoiding(null)} />}
        </Layout>
    )
}

function VoidModal({ sale, onClose }) {
    const [reason, setReason] = useState('')
    const [error, setError] = useState('')
    const [busy, setBusy] = useState(false)
    const back = sale.payment_type === 'utang' ? sale.utang_paid : sale.total_amount

    const submit = event => {
        event.preventDefault()
        setBusy(true)
        router.post(`/sales/${sale.id}/void`, { reason }, {
            preserveState: true,
            preserveScroll: true,
            onSuccess: onClose,
            onError: errors => setError(errors.reason || 'Try again.'),
            onFinish: () => setBusy(false),
        })
    }

    return (
        <Modal small title={`Void ${sale.receipt_no}?`} onClose={onClose}>
            <form onSubmit={submit}>
                <p className="tt-muted">
                    The items go back to the stock{sale.payment_type === 'utang' && ' and the utang is closed'}.{' '}
                    {back > 0 ? <>Give back <b className="tt-gold">{peso(back)}</b> to the customer.</> : 'There is no money to give back.'} This can not be undone.
                </p>
                <div className="tt-filters">
                    {['Wrong item', 'Wrong quantity', 'Customer returned it'].map(text => (
                        <button type="button" key={text} className={reason === text ? 'active' : ''} onClick={() => setReason(text)}>{text}</button>
                    ))}
                </div>
                <Field label="Reason" error={error}>
                    <input className="product-input" required maxLength="255" value={reason} onChange={event => setReason(event.target.value)} />
                </Field>
                <button type="submit" className="product-primary-button tt-full" disabled={busy || !reason.trim()}>{busy ? 'Saving...' : 'Void sale'}</button>
            </form>
        </Modal>
    )
}
