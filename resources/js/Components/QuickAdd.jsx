import { useEffect, useRef, useState } from 'react'
import { router, usePage } from '@inertiajs/react'
import BarcodeScanner from './BarcodeScanner'
import Modal, { Field } from './Modal'
import { cents, peso, sameBarcode, warnAt } from '../lib'

const EMPTY = { barcode: '', name: '', price: '', cost: '', stock: '' }

const LOOKUP = {
    busy: 'Looking for the name...',
    store: 'From your other store',
    online: 'From Open Food Facts, check it',
    none: 'Not found online, type the name',
}

// a new product with only a name and a price, the rest can be filled in later.
// Products page: one after another. POS (selling): one item, then it goes to the cart
export default function QuickAdd({ start = {}, selling = false, onSaved, onFullForm, onClose }) {
    const { products } = usePage().props
    const [item, setItem] = useState({ ...EMPTY, ...start })
    const [lookup, setLookup] = useState(null)
    const [next, setNext] = useState('scan')          // after saving: scan or type the next one
    const [added, setAdded] = useState([])
    const [errors, setErrors] = useState({})
    const [busy, setBusy] = useState(false)
    const [scannerOpen, setScannerOpen] = useState(false)
    const [scanStatus, setScanStatus] = useState(null)
    const nameRef = useRef(null)
    const priceRef = useRef(null)
    const askRef = useRef(0)
    const filledRef = useRef({})                      // what the lookup filled in

    const set = (field, value) => setItem(current => ({ ...current, [field]: value }))

    const findName = async barcode => {
        const ask = ++askRef.current
        setLookup('busy')
        priceRef.current?.focus() // the price can be typed while we look
        let found = null
        try {
            const response = await fetch(`/products/name/${encodeURIComponent(barcode)}`, { headers: { Accept: 'application/json' } })
            if (response.ok) found = (await response.json()).found
        } catch {
            // no connection: type the name
        }
        if (ask !== askRef.current) return // another item was scanned or saved meanwhile
        setLookup(found?.source ?? 'none')
        if (found) {
            const price = found.price != null ? String(found.price) : ''
            filledRef.current = { name: found.name, price }
            setItem(current => ({ ...current, name: current.name || found.name, price: current.price || price }))
        } else if (!priceRef.current?.value) {
            nameRef.current?.focus()
        }
    }

    useEffect(() => {
        if (start.barcode) findName(start.barcode)
        else (start.name ? priceRef : nameRef).current?.focus()
        return () => { askRef.current++ }
    }, [])

    const scanned = code => {
        const known = products.find(product => sameBarcode(product.barcode, code) || sameBarcode(product.sku, code))
        if (known) return setScanStatus({ type: 'error', text: `Already added: ${known.name}, ${peso(known.unit_price)}. Scan the next one.` })

        setScannerOpen(false)
        setErrors({})
        // keep what was typed, but not the name of the item scanned before
        const filled = filledRef.current
        filledRef.current = {}
        setItem(current => ({
            ...current,
            barcode: code,
            name: current.name === filled.name ? '' : current.name,
            price: current.price === filled.price ? '' : current.price,
        }))
        findName(code)
    }

    const openScanner = () => {
        setScanStatus(null)
        setScannerOpen(true)
    }

    const save = then => {
        if (busy) return
        if (!item.name.trim()) return nameRef.current?.focus()
        if (cents(item.price) <= 0) return priceRef.current?.focus()
        const counted = item.stock !== ''

        setNext(then)
        setBusy(true)
        setErrors({})
        router.post('/products', {
            quick: true,
            name: item.name.trim(),
            barcode: item.barcode,
            unit_price: cents(item.price) / 100,
            cost_price: item.cost,
            pieces_per_pack: 1,
            track_stock: counted, // no number = not counted, it can always be sold
            ...(counted ? { stock_quantity: item.stock, restock_threshold: warnAt(item.stock) } : {}),
        }, {
            preserveState: true,
            preserveScroll: true,
            onSuccess: page => {
                const product = page.props.products?.find(entry => entry.id === page.props.flash?.product)
                if (!product) return
                if (selling) return onSaved(product)
                askRef.current++
                filledRef.current = {}
                setAdded(current => [product, ...current])
                setItem(EMPTY)
                setLookup(null)
                if (then === 'scan') openScanner()
                else nameRef.current?.focus()
            },
            onError: setErrors,
            onNetworkError: () => {
                setErrors({ name: 'No connection. Try again.' })
                return false
            },
            onFinish: () => setBusy(false),
        })
    }

    // Enter = go to the empty field, or save
    const onKeyDown = event => {
        if (event.key !== 'Enter' || event.target.tagName !== 'INPUT') return
        event.preventDefault()
        save(next)
    }

    const sameName = products.find(product => product.name.trim().toLowerCase() === item.name.trim().toLowerCase())
    const number = { className: 'product-input', type: 'number', min: '0' }

    return (
        <Modal small top={selling} title={selling ? '＋ New item' : '⚡ Quick add'} onClose={onClose}>
            <form onSubmit={event => event.preventDefault()} onKeyDown={onKeyDown}>
                {added.length > 0 && (
                    <div className="barcode-notice barcode-notice--success qa-added" role="status">
                        <span>✅ {added[0].name}, {peso(added[0].unit_price)} · code {added[0].quick_code}</span>
                        <small>{added.length} added</small>
                    </div>
                )}

                <div className="qa-barcode">
                    {item.barcode
                        ? <span>Barcode <b>{item.barcode}</b></span>
                        : <span>{selling ? 'No barcode' : 'No barcode? Just type the name.'}</span>}
                    {!selling && <button type="button" className="product-secondary-button" onClick={openScanner}>📷 Scan</button>}
                </div>
                {errors.barcode && <p className="tt-error">{errors.barcode}</p>}

                <Field label="Name" hint={LOOKUP[lookup]} error={errors.name}>
                    <input ref={nameRef} className="product-input" maxLength="255" autoComplete="off" placeholder="e.g. Itlog" value={item.name} onChange={event => set('name', event.target.value)} />
                </Field>
                {sameName && <p className="qa-same">You already have “{sameName.name}” for {peso(sameName.unit_price)}.</p>}
                <Field label="Price (₱)" error={errors.unit_price}>
                    <input ref={priceRef} {...number} step="0.01" max="999999" inputMode="decimal" placeholder="0.00" value={item.price} onChange={event => set('price', event.target.value)} />
                </Field>

                <details className="qa-more">
                    <summary>Cost and stock (you can do this later)</summary>
                    <div className="tt-two">
                        <Field label="Cost (₱)" hint="what you paid" error={errors.cost_price}>
                            <input {...number} step="0.0001" inputMode="decimal" placeholder="not known yet" value={item.cost} onChange={event => set('cost', event.target.value)} />
                        </Field>
                        <Field label="Stock" hint="pieces" error={errors.stock_quantity}>
                            <input {...number} step="1" inputMode="numeric" placeholder="do not count" value={item.stock} onChange={event => set('stock', event.target.value)} />
                        </Field>
                    </div>
                </details>

                {selling ? (
                    <button type="button" className="product-primary-button tt-full" disabled={busy} onClick={() => save('cart')}>{busy ? 'Saving...' : 'Save and add to cart'}</button>
                ) : (
                    <div className="qa-buttons">
                        <button type="button" className="product-primary-button" disabled={busy} onClick={() => save('scan')}>Save, scan next 📷</button>
                        <button type="button" className="product-secondary-button" disabled={busy} onClick={() => save('type')}>Save, type next ⌨️</button>
                    </div>
                )}
                {onFullForm && (
                    <button type="button" className="qa-full" onClick={() => onFullForm({ barcode: item.barcode, name: item.name, unit_price: item.price, cost_price: item.cost })}>
                        Sold by pack and tingi, or with a photo? Use the full form
                    </button>
                )}
            </form>

            <BarcodeScanner
                open={scannerOpen}
                continuous
                status={scanStatus}
                title="Scan a new item"
                helper="Items you already have are skipped."
                onClose={() => setScannerOpen(false)}
                onDetected={scanned}
            />
        </Modal>
    )
}
