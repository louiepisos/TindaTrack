import { useState } from 'react'
import { router, usePage } from '@inertiajs/react'
import Layout from '../../Components/Layout'
import Modal, { Field } from '../../Components/Modal'
import { cents, peso } from '../../lib'

// UtangPage - nag-track sa customer credits/installment payments
// "Utang" = debt/credit sa Filipino language

const STATUS = {
    unpaid: ['red', 'Unpaid'],
    partial: ['gold', 'Partial'],
    paid: ['green', 'Paid'],
    voided: ['off', 'Voided'],
}
const FILTERS = [['open', 'Not paid yet'], ['paid', 'Paid'], ['voided', 'Voided'], ['all', 'All']]

export default function UtangPage() {
    const { utangs, totalUnpaid, store } = usePage().props
    const [search, setSearch] = useState('')
    const [filter, setFilter] = useState('open')
    const [paying, setPaying] = useState(null)

    const term = search.trim().toLowerCase()
    const shown = utangs.filter(utang =>
        utang.customer_name.toLowerCase().includes(term)
        && (filter === 'all' || utang.status === filter || (filter === 'open' && ['unpaid', 'partial'].includes(utang.status))))

    return (
        <Layout>
            <div className="tt-head">
                <div>
                    <h1>📋 Utang</h1>
                    <p className="tt-muted">{store.emoji} {store.name}</p>
                </div>
                <div className="tt-stat"><span>Total unpaid</span><b className="tt-red">{peso(totalUnpaid)}</b></div>
            </div>

            <div className="tt-filters">
                <input type="search" className="product-input" value={search} onChange={event => setSearch(event.target.value)} placeholder="🔍 Customer name" aria-label="Search customer" />
                {FILTERS.map(([value, label]) => (
                    <button type="button" key={value} className={filter === value ? 'active' : ''} onClick={() => setFilter(value)}>{label}</button>
                ))}
            </div>

            <div className="tt-list">
                {!shown.length && <div className="products-empty-state"><div>📋</div><h3>No utang here</h3></div>}
                {shown.map(utang => (
                    <article className="tt-card utang" key={utang.id}>
                        <div className="sale-head">
                            <span>
                                <strong>{utang.customer_name}</strong>
                                <small>{utang.created_at}{utang.contact_number && ` · ${utang.contact_number}`}</small>
                            </span>
                            <span className="tt-right">
                                <b className={utang.remaining > 0 ? 'tt-red' : 'tt-green'}>{peso(utang.remaining)}</b>
                                <em className={`tt-pill tt-pill--${STATUS[utang.status][0]}`}>{STATUS[utang.status][1]}</em>
                            </span>
                        </div>

                        <details>
                            <summary>{utang.items.length} item{utang.items.length === 1 ? '' : 's'} · Total {peso(utang.total_amount)}</summary>
                            {utang.items.map(item => (
                                <div className="sale-item" key={item.id}>
                                    <span>{item.emoji} {item.name}{item.is_tingi && <em className="pos-unit pos-unit--tingi">tingi</em>}</span>
                                    <small>× {item.qty}</small>
                                    <b>{peso(item.total)}</b>
                                </div>
                            ))}
                        </details>
                        {utang.payments.length > 0 && (
                            <details open={utang.status === 'partial'}>
                                <summary>Payments · {peso(utang.paid_amount)}</summary>
                                {utang.payments.map(payment => (
                                    <div className="sale-item" key={payment.id}>
                                        <span>{payment.at}<small>{[payment.by, payment.note].filter(Boolean).join(' · ')}</small></span>
                                        <b className={payment.amount < 0 ? 'tt-red' : 'tt-green'}>{peso(payment.amount)}</b>
                                    </div>
                                ))}
                            </details>
                        )}

                        {utang.remaining > 0 && <button type="button" className="product-primary-button" onClick={() => setPaying(utang)}>Record payment</button>}
                    </article>
                ))}
            </div>

            {paying && <PayModal utang={paying} onClose={() => setPaying(null)} />}
        </Layout>
    )
}

function PayModal({ utang, onClose }) {
    const [amount, setAmount] = useState('')
    const [note, setNote] = useState('')
    const [errors, setErrors] = useState({})
    const [busy, setBusy] = useState(false)

    const submit = event => {
        event.preventDefault()
        setBusy(true)
        router.post(`/utang/${utang.id}/pay`, { amount: cents(amount) / 100, note }, {
            preserveState: true,
            preserveScroll: true,
            onSuccess: onClose,
            onError: setErrors,
            onFinish: () => setBusy(false),
        })
    }

    return (
        <Modal small title={`Payment of ${utang.customer_name}`} onClose={onClose}>
            <form onSubmit={submit}>
                <p className="tt-muted">Left to pay: <b className="tt-red">{peso(utang.remaining)}</b></p>
                <Field label="Amount (₱)" error={errors.amount}>
                    <input autoFocus className="product-input pos-cash" type="number" min="0.01" max={utang.remaining} step="0.01" inputMode="decimal" required
                        value={amount} onChange={event => setAmount(event.target.value)} />
                </Field>
                <div className="tt-filters">
                    <button type="button" onClick={() => setAmount(utang.remaining.toFixed(2))}>Pay all · {peso(utang.remaining)}</button>
                </div>
                <Field label="Note" hint="optional" error={errors.note}>
                    <input className="product-input" maxLength="255" value={note} onChange={event => setNote(event.target.value)} />
                </Field>
                <button type="submit" className="product-primary-button tt-full" disabled={busy || cents(amount) <= 0}>{busy ? 'Saving...' : 'Save payment'}</button>
            </form>
        </Modal>
    )
}
