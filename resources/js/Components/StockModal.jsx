import { useState } from 'react'
import { router } from '@inertiajs/react'
import Modal, { Field } from './Modal'
import { warnAt } from '../lib'

// new delivery or newly cooked servings.
// a product that is not counted yet can start counting here: what is left + what arrived
export default function StockModal({ product, onClose }) {
    const starting = !product.track_stock
    const [left, setLeft] = useState({})
    const [arrived, setArrived] = useState({})
    const [warn, setWarn] = useState(null)      // null = use our own suggestion
    const [errors, setErrors] = useState({})
    const [busy, setBusy] = useState(false)

    const count = ({ packs, loose }) => Number(packs || 0) * product.pieces_per_pack + Number(loose || 0)
    const total = count(arrived) + (starting ? count(left) : 0)

    const send = (url, data) => {
        setBusy(true)
        setErrors({})
        router.post(`/products/${product.id}/${url}`, data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: onClose,
            onError: setErrors,
            onFinish: () => setBusy(false),
        })
    }

    const submit = event => {
        event.preventDefault()
        send('stock', { pieces: count(arrived), ...(starting ? { left: count(left), restock_threshold: warn ?? warnAt(total) } : {}) })
    }

    return (
        <Modal small title={`Add stock: ${product.name}`} onClose={onClose}>
            <form onSubmit={submit}>
                <p className="tt-muted stock-now">{starting ? 'Not counted yet. Count it once now, then every sale is subtracted.' : `Now: ${product.stock_label}`}</p>
                {starting && <Count label="Still on the shelf" product={product} value={left} onChange={setLeft} autoFocus />}
                <Count label={starting ? 'Just arrived' : 'New'} product={product} value={arrived} onChange={setArrived} autoFocus={!starting} />
                {starting && (
                    <Field label={`Warn me when only this many ${product.unit} are left`}>
                        <input className="product-input" type="number" min="0" step="1" inputMode="numeric" value={warn ?? (total ? warnAt(total) : '')} onChange={event => setWarn(event.target.value)} />
                    </Field>
                )}
                {Object.values(errors)[0] && <p className="tt-error" role="alert">{Object.values(errors)[0]}</p>}
                <button type="submit" className="product-primary-button tt-full" disabled={busy || total < 1}>
                    {starting ? 'Start counting' : 'Add'}{total ? `: ${total} ${product.unit}` : ''}
                </button>
                {starting && (
                    <button type="button" className="product-secondary-button tt-full stock-skip" disabled={busy} onClick={() => send('available', { is_available: true })}>
                        Refilled, do not count
                    </button>
                )}
            </form>
        </Modal>
    )
}

// packs + loose pieces, or only pieces
function Count({ label, product, value, onChange, autoFocus }) {
    const input = (field, focus) => (
        <input autoFocus={focus} className="product-input" type="number" min="0" step="1" inputMode="numeric" placeholder="0"
            value={value[field] ?? ''} onChange={event => onChange({ ...value, [field]: event.target.value })} />
    )

    if (product.pieces_per_pack <= 1) return <Field label={`${label} (${product.unit})`}>{input('loose', autoFocus)}</Field>
    return (
        <div className="stock-count">
            <Field label={`${label}: ${product.pack_unit}s`} hint={`${product.pieces_per_pack} ${product.unit} each`}>{input('packs', autoFocus)}</Field>
            <Field label={`+ loose ${product.unit}`}>{input('loose', false)}</Field>
        </div>
    )
}
