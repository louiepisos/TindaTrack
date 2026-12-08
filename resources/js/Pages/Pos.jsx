import { useMemo, useState } from 'react'
import { router, usePage } from '@inertiajs/react'
import BarcodeScanner from '../Components/BarcodeScanner'
import Layout from '../Components/Layout'
import Modal, { Field } from '../Components/Modal'
import QuickAdd from '../Components/QuickAdd'
import { cents, newKey, peso, sameBarcode } from '../lib'

// a new store starts with an empty cart
export default function PosPage() {
    const { store } = usePage().props
    return <Layout wide><Pos key={store.id} /></Layout>
}

// smaller number = better match, null = no match
function matchRank(product, term) {
    if (String(product.quick_code) === term || sameBarcode(product.barcode, term) || sameBarcode(product.sku, term)) return 0
    const name = product.name.toLowerCase()
    const words = `${name} ${(product.aliases || '').toLowerCase()}`
    if (name.startsWith(term)) return 1
    if (words.split(/[\s,]+/).some(word => word.startsWith(term))) return 2
    if (words.includes(term)) return 3
    if ((product.sku || '').toLowerCase().includes(term)) return 4
    return null
}

const canSell = product => product.is_available && (!product.track_stock || product.stock > 0)

function Pos() {
    const { products, customers, store, auth } = usePage().props
    const isOwner = auth.user.is_owner

    // cart line: { key, product_id, tingi, qty, price } - price only when the owner changed it
    // misc line: { key, name, price, qty }
    const [cart, setCart] = useState([])
    const [cartKey, setCartKey] = useState(newKey)
    const [search, setSearch] = useState('')
    const [category, setCategory] = useState('')
    const [asking, setAsking] = useState(null)       // product: pack or tingi?
    const [miscOpen, setMiscOpen] = useState(false)
    const [scannerOpen, setScannerOpen] = useState(false)
    const [adding, setAdding] = useState(null)       // owner: a new product, then into the cart
    const [marking, setMarking] = useState(null)     // tap marks an item: 'low' = almost out, 'out' = sold out
    const [cartOpen, setCartOpen] = useState(false)  // phone: the cart covers the products
    const [notice, setNotice] = useState(null)
    const [done, setDone] = useState(null)           // the saved sale, shows the change

    const byId = useMemo(() => new Map(products.map(product => [product.id, product])), [products])
    const categories = useMemo(() => [...new Set(products.map(product => product.category).filter(Boolean))].sort(), [products])

    const shown = useMemo(() => {
        const term = search.trim().toLowerCase()
        return products
            .map(product => ({ product, rank: term ? matchRank(product, term) : 0 }))
            .filter(({ product, rank }) => rank !== null && (term || !category || product.category === category))
            .sort((a, b) => a.rank - b.rank
                || canSell(b.product) - canSell(a.product)
                || b.product.is_favorite - a.product.is_favorite
                || b.product.sold_7d - a.product.sold_7d
                || a.product.name.localeCompare(b.product.name))
            .map(({ product }) => product)
    }, [products, search, category])

    const say = (type, text) => setNotice({ type, text })

    // ── cart ──

    const lines = cart.map(line => {
        if (!line.product_id) return { ...line, emoji: '🧾', label: line.name, unitPrice: line.price }
        const product = byId.get(line.product_id)
        if (!product) return { ...line, emoji: '❓', label: 'Not sold here anymore', unitPrice: 0 }
        return {
            ...line,
            product,
            emoji: product.emoji,
            label: product.name,
            unit: product.has_tingi ? (line.tingi ? product.unit : product.pack_unit) : null,
            unitPrice: line.price ?? (line.tingi ? product.tingi_price : product.unit_price),
        }
    })
    const totalCents = lines.reduce((sum, line) => sum + cents(line.unitPrice) * line.qty, 0)
    const itemCount = cart.reduce((sum, line) => sum + line.qty, 0)

    const piecesOf = (product, tingi) => tingi ? 1 : Math.max(1, product.pieces_per_pack)
    const piecesInCart = product => cart
        .filter(line => line.product_id === product.id)
        .reduce((sum, line) => sum + line.qty * piecesOf(product, line.tingi), 0)

    const hasRoom = (product, morePieces) => {
        if (!product.is_available) {
            say('error', `${product.name} is sold out.`)
            return false
        }
        if (product.track_stock && piecesInCart(product) + morePieces > product.stock) {
            say('error', `Not enough stock for ${product.name}. Left: ${product.stock_label}.`)
            return false
        }
        return true
    }

    const add = (product, tingi = false) => {
        setAsking(null)
        if (!hasRoom(product, piecesOf(product, tingi))) return
        setCart(current => {
            const same = current.find(line => line.product_id === product.id && line.tingi === tingi)
            return same
                ? current.map(line => line === same ? { ...line, qty: line.qty + 1 } : line)
                : [...current, { key: newKey(), product_id: product.id, tingi, qty: 1 }]
        })
        say('success', `Added ${product.name}${product.has_tingi ? ` (1 ${tingi ? product.unit : product.pack_unit})` : ''}`)
    }

    const setQty = (line, qty) => {
        if (qty < 1) return setCart(cart.filter(item => item.key !== line.key))
        if (line.product && qty > line.qty && !hasRoom(line.product, (qty - line.qty) * piecesOf(line.product, line.tingi))) return
        setCart(cart.map(item => item.key === line.key ? { ...item, qty: Math.min(qty, 9999) } : item))
    }
    const setPrice = (line, price) => setCart(cart.map(item => item.key === line.key ? { ...item, price } : item))

    // ── finding items ──

    const pick = product => {
        if (marking) {
            const [url, data] = marking === 'low' ? ['low', { is_low: !product.is_low }] : ['available', { is_available: !product.is_available }]
            router.post(`/products/${product.id}/${url}`, data, { preserveState: true, preserveScroll: true })
        } else if (product.has_tingi && canSell(product)) {
            setAsking(product)
        } else {
            add(product)
        }
    }

    // each product decides what its barcode adds: a pack, one piece, or ask
    const addScanned = product => {
        if (!product.has_tingi) add(product)
        else if (product.scan_as === 'ask') setAsking(product)
        else add(product, product.scan_as === 'tingi')
    }

    const scanned = async code => {
        const known = products.find(product => sameBarcode(product.barcode, code)) || products.find(product => sameBarcode(product.sku, code))
        if (known) return addScanned(known)

        // maybe the owner added it just now
        try {
            const response = await fetch(`/products/barcode/${encodeURIComponent(code)}`, { headers: { Accept: 'application/json' } })
            if (response.ok) {
                const { product } = await response.json()
                router.reload({ only: ['products'], onSuccess: () => addScanned(product) })
                return
            }
            if (response.status !== 404) say('error', 'Could not look up the barcode. Try again.')
            else if (isOwner) setAdding({ barcode: code })
            else say('error', `No product has barcode ${code}. Use ＋ Misc to sell it.`)
        } catch {
            say('error', 'No connection. Try again.')
        }
    }

    // Enter adds the first result. a barcode gun also types the code and presses Enter
    const onSearchKey = event => {
        if (event.key !== 'Enter') return
        event.preventDefault()
        const term = search.trim()
        if (!term) return
        const isBarcode = /^\d{8,14}$/.test(term)
        if (isBarcode) scanned(term)
        else if (shown.length) pick(shown[0])
        else return say('error', `Nothing found for "${term}".`)
        setSearch('')
    }

    const finish = sale => {
        setDone(sale)
        setCart([])
        setCartKey(newKey())
        setCartOpen(false)
        setNotice(null)
    }

    return (
        <div className={`pos ${cartOpen ? 'pos--cart-open' : ''}`}>
            <section className="pos-products">
                <div className="pos-search">
                    <input
                        className="product-input"
                        type="search"
                        value={search}
                        onChange={event => setSearch(event.target.value)}
                        onKeyDown={onSearchKey}
                        placeholder="🔍 Code, name or barcode"
                        aria-label="Find an item by quick code, name or barcode"
                        autoFocus={window.matchMedia('(pointer: fine)').matches}
                        autoComplete="off"
                    />
                    <button type="button" className="product-secondary-button" onClick={() => setScannerOpen(true)}>📷 <span>Scan</span></button>
                    <button type="button" className="product-secondary-button" onClick={() => setMiscOpen(true)}>＋ Misc</button>
                </div>

                <div className="pos-chips">
                    <button type="button" className={marking === 'low' ? 'active' : ''} onClick={() => setMarking(marking === 'low' ? null : 'low')}>🔔 Almost out</button>
                    <button type="button" className={marking === 'out' ? 'active' : ''} onClick={() => setMarking(marking === 'out' ? null : 'out')}>🚫 Sold out</button>
                    <button type="button" className={!category ? 'active' : ''} onClick={() => setCategory('')}>All</button>
                    {categories.map(name => (
                        <button type="button" key={name} className={category === name ? 'active' : ''} onClick={() => setCategory(name)}>{name}</button>
                    ))}
                </div>

                {marking && (
                    <div className="barcode-notice barcode-notice--error pos-marking">
                        {marking === 'low' ? 'Tap what is almost out, it goes on the buying list. Tap again to undo.' : 'Tap an item to mark it sold out or available.'}
                        <button type="button" onClick={() => setMarking(null)}>Done</button>
                    </div>
                )}
                {notice && !marking && (
                    <button type="button" className={`barcode-notice barcode-notice--${notice.type} pos-notice`} role="status" onClick={() => setNotice(null)}>{notice.text}</button>
                )}

                <div className="pos-grid">
                    {shown.map(product => (
                        <ProductCard
                            key={product.id}
                            product={product}
                            inCart={cart.filter(line => line.product_id === product.id).reduce((sum, line) => sum + line.qty, 0)}
                            marking={!!marking}
                            onPick={() => pick(product)}
                            onAdd={tingi => add(product, tingi)}
                        />
                    ))}
                </div>
                {!shown.length && (
                    <div className="products-empty-state">
                        <div>🔍</div>
                        <h3>{products.length ? 'Nothing found' : 'No products in this store yet'}</h3>
                        <p>{products.length ? 'Try another word, or use ＋ Misc for an item without a product.' : 'The owner adds them on the Products page.'}</p>
                        {isOwner && search.trim() && (
                            <button type="button" className="product-primary-button" onClick={() => setAdding(/^\d{8,14}$/.test(search.trim()) ? { barcode: search.trim() } : { name: search.trim() })}>＋ Add “{search.trim()}”</button>
                        )}
                    </div>
                )}
            </section>

            <Cart
                key={cartKey}
                cartKey={cartKey}
                lines={lines}
                totalCents={totalCents}
                storeId={store.id}
                customers={customers}
                isOwner={isOwner}
                onQty={setQty}
                onPrice={setPrice}
                onClear={() => { setCart([]); setCartKey(newKey()); setCartOpen(false) }}
                onBack={() => setCartOpen(false)}
                onSaved={finish}
            />

            {/* phone: always shows the total, opens the cart */}
            <button type="button" className="pos-bar" disabled={!cart.length} onClick={() => setCartOpen(true)}>
                <span>{cart.length ? `🛒 ${itemCount} item${itemCount === 1 ? '' : 's'}` : 'Tap an item to add it'}</span>
                <b>{peso(totalCents / 100)}</b>
            </button>

            <BarcodeScanner
                open={scannerOpen}
                continuous
                paused={!!asking || !!adding}
                status={notice}
                title="Scan items"
                helper="Keep scanning, each item goes to the cart. Close when finished."
                onClose={() => setScannerOpen(false)}
                onDetected={scanned}
            />

            {asking && (
                <Modal small top title={`${asking.emoji} ${asking.name}`} onClose={() => setAsking(null)}>
                    <div className="pos-ask">
                        <button type="button" onClick={() => add(asking, false)} disabled={asking.track_stock && asking.stock - piecesInCart(asking) < asking.pieces_per_pack}>
                            <span>1 {asking.pack_unit}</span><b>{peso(asking.unit_price)}</b><small>{asking.pieces_per_pack} {asking.unit}</small>
                        </button>
                        <button type="button" className="pos-ask-tingi" onClick={() => add(asking, true)}>
                            <span>Tingi</span><b>{peso(asking.tingi_price)}</b><small>1 {asking.unit}</small>
                        </button>
                    </div>
                    <p className="tt-muted tt-center">Left: {asking.stock_label}</p>
                </Modal>
            )}

            {adding && (
                <QuickAdd
                    selling
                    start={adding}
                    onClose={() => setAdding(null)}
                    onSaved={product => {
                        setAdding(null)
                        setSearch('')
                        add(product)
                    }}
                />
            )}

            {miscOpen && (
                <MiscModal
                    onClose={() => setMiscOpen(false)}
                    onAdd={item => {
                        setCart(current => [...current, { key: newKey(), qty: 1, ...item }])
                        say('success', `Added ${item.name}`)
                        setMiscOpen(false)
                    }}
                />
            )}

            {done && (
                <Modal small top title={done.payment_type === 'utang' ? '📋 Utang saved' : '✅ Sale saved'} onClose={() => setDone(null)}>
                    <div className="pos-done">
                        {done.payment_type === 'utang'
                            ? <><span>{done.customer} owes</span><b>{peso(done.total)}</b></>
                            : <><span>Change</span><b>{peso(done.change)}</b></>}
                        <small>{done.receipt_no} · Total {peso(done.total)}</small>
                    </div>
                    <button type="button" autoFocus className="product-primary-button tt-full" onClick={() => setDone(null)}>Next customer</button>
                </Modal>
            )}
        </div>
    )
}

function ProductCard({ product, inCart, marking, onPick, onAdd }) {
    const sellable = canSell(product)
    const split = product.has_tingi && sellable && !marking // two buttons: pack and tingi
    const packOk = !product.track_stock || product.stock >= product.pieces_per_pack
    const Box = split ? 'div' : 'button'

    return (
        <Box
            {...(split ? {} : { type: 'button', onClick: onPick, disabled: !sellable && !marking })}
            className={`pos-card ${inCart ? 'pos-card--in' : ''} ${sellable ? '' : 'pos-card--out'}`}
        >
            {inCart > 0 && <i className="pos-badge">{inCart}</i>}
            <span className="pos-code">{product.is_favorite && '⭐'}{product.quick_code}</span>
            {product.photo_url
                ? <img src={product.photo_url} alt="" loading="lazy" />
                : <span className="pos-emoji">{product.emoji}</span>}
            <strong>{product.name}</strong>
            {split ? (
                <span className="pos-split">
                    <button type="button" disabled={!packOk} onClick={() => onAdd(false)}><small>{product.pack_unit}</small>{peso(product.unit_price)}</button>
                    <button type="button" className="pos-tingi" onClick={() => onAdd(true)}><small>tingi</small>{peso(product.tingi_price)}</button>
                </span>
            ) : (
                <span className="pos-price">{peso(product.unit_price)}</span>
            )}
            <small className={`pos-stock pos-stock--${product.status}`}>{product.is_low && '🔔 '}{sellable || !product.is_available ? product.stock_label : 'Out of stock'}</small>
        </Box>
    )
}

function Cart({ cartKey, lines, totalCents, storeId, customers, isOwner, onQty, onPrice, onClear, onBack, onSaved }) {
    const [payment, setPayment] = useState('paid')
    const [cash, setCash] = useState('')
    const [customer, setCustomer] = useState('')
    const [contact, setContact] = useState('')
    const [errors, setErrors] = useState({})
    const [busy, setBusy] = useState(false)

    const total = totalCents / 100
    const change = cents(cash) - totalCents
    const bills = [20, 50, 100, 200, 500, 1000].filter(bill => bill * 100 > totalCents).slice(0, 4)
    const ready = lines.length > 0 && (payment === 'paid' ? cash !== '' && change >= 0 : customer.trim() !== '')

    const submit = event => {
        event.preventDefault()
        if (!ready || busy) return
        setBusy(true)
        setErrors({})
        router.post('/sales', {
            store_id: storeId,
            client_key: cartKey,
            items: lines.map(line => line.product_id
                ? { product_id: line.product_id, quantity: line.qty, is_tingi: line.tingi, ...(isOwner && line.price != null ? { price: cents(line.price) / 100 } : {}) }
                : { name: line.name, price: line.price, quantity: line.qty }),
            total_amount: total, // only to check that we saw the right total
            payment_type: payment,
            amount_given: payment === 'paid' ? cents(cash) / 100 : null,
            customer_name: customer,
            contact_number: contact,
        }, {
            preserveState: true,
            preserveScroll: true,
            onSuccess: page => page.props.flash?.sale && onSaved(page.props.flash.sale),
            onError: setErrors,
            onNetworkError: () => {
                setErrors({ cart: 'No connection. Press again, the sale will not be saved twice.' })
                return false
            },
            onFinish: () => setBusy(false),
        })
    }

    return (
        <form className="pos-cart" onSubmit={submit}>
            <div className="pos-cart-head">
                <button type="button" className="pos-back" onClick={onBack}>← Add more</button>
                <h2>Cart</h2>
                {lines.length > 0 && <button type="button" className="pos-clear" onClick={() => confirm('Remove all items?') && onClear()}>Clear</button>}
            </div>

            <div className="pos-lines">
                {!lines.length && <p className="tt-muted tt-center">The cart is empty.</p>}
                {lines.map(line => (
                    <div className="pos-line" key={line.key}>
                        <span className="pos-line-emoji">{line.emoji}</span>
                        <div className="pos-line-name">
                            <strong>{line.label}</strong>
                            <small>
                                {isOwner && line.product ? (
                                    <>₱<input
                                        type="number" min="0.01" step="0.01" inputMode="decimal"
                                        aria-label={`Price of ${line.label}`}
                                        value={line.unitPrice}
                                        onChange={event => onPrice(line, event.target.value)}
                                    /></>
                                ) : peso(line.unitPrice)}
                                {line.unit && <em className={line.tingi ? 'pos-unit pos-unit--tingi' : 'pos-unit'}>{line.tingi ? `tingi · ${line.unit}` : line.unit}</em>}
                            </small>
                        </div>
                        <div className="pos-qty">
                            <button type="button" aria-label={`Less ${line.label}`} onClick={() => onQty(line, line.qty - 1)}>{line.qty === 1 ? '🗑' : '−'}</button>
                            <input
                                type="number" min="1" inputMode="numeric" aria-label={`Quantity of ${line.label}`}
                                value={line.qty}
                                onFocus={event => event.target.select()}
                                onChange={event => parseInt(event.target.value) >= 1 && onQty(line, parseInt(event.target.value))}
                            />
                            <button type="button" aria-label={`More ${line.label}`} onClick={() => onQty(line, line.qty + 1)}>+</button>
                        </div>
                        <b className="pos-line-total">{peso(cents(line.unitPrice) * line.qty / 100)}</b>
                    </div>
                ))}
            </div>

            <div className="pos-pay">
                <div className="pos-total"><span>Total</span><b>{peso(total)}</b></div>

                <div className="tt-tabs">
                    <button type="button" className={payment === 'paid' ? 'active' : ''} onClick={() => setPayment('paid')}>💵 Cash</button>
                    <button type="button" className={payment === 'utang' ? 'active tt-tab-red' : ''} onClick={() => setPayment('utang')}>📋 Utang</button>
                </div>

                {payment === 'paid' ? (
                    <>
                        <div className="pos-bills">
                            <button type="button" disabled={!lines.length} onClick={() => setCash(total.toFixed(2))}>Exact</button>
                            {bills.map(bill => <button type="button" key={bill} disabled={!lines.length} onClick={() => setCash(String(bill))}>₱{bill}</button>)}
                        </div>
                        <input
                            className="product-input pos-cash" type="number" min="0" step="0.01" inputMode="decimal"
                            placeholder="Cash from customer" aria-label="Cash from customer"
                            value={cash} onChange={event => setCash(event.target.value)}
                        />
                        {cash !== '' && lines.length > 0 && (
                            <div className={change >= 0 ? 'pos-change' : 'pos-change pos-change--short'}>
                                <span>{change >= 0 ? 'Change' : 'Short'}</span><b>{peso(Math.abs(change) / 100)}</b>
                            </div>
                        )}
                        {errors.amount_given && <p className="tt-error">{errors.amount_given}</p>}
                    </>
                ) : (
                    <>
                        <input
                            className="product-input" list="utang-names" maxLength="255" autoComplete="off"
                            placeholder="Customer name" aria-label="Customer name"
                            value={customer} onChange={event => setCustomer(event.target.value)}
                        />
                        <datalist id="utang-names">{customers.map(name => <option key={name} value={name} />)}</datalist>
                        <input
                            className="product-input" type="tel" maxLength="50"
                            placeholder="Contact number (optional)" aria-label="Contact number"
                            value={contact} onChange={event => setContact(event.target.value)}
                        />
                        {errors.customer_name && <p className="tt-error">{errors.customer_name}</p>}
                    </>
                )}

                {Object.entries(errors)
                    .filter(([field]) => !['amount_given', 'customer_name'].includes(field))
                    .map(([field, text]) => <p className="tt-error" role="alert" key={field}>{text}</p>)}

                <button type="submit" className="product-primary-button tt-full pos-submit" disabled={!ready || busy}>
                    {busy ? 'Saving...' : payment === 'paid' ? `Complete sale · ${peso(total)}` : `Save utang · ${peso(total)}`}
                </button>
            </div>
        </form>
    )
}

// something without a product, like load
function MiscModal({ onAdd, onClose }) {
    const [name, setName] = useState('')
    const [price, setPrice] = useState('')

    // "load 50" also fills in the price
    const changeName = value => {
        const before = name.match(/\s(\d+(?:\.\d{1,2})?)$/)?.[1] ?? ''
        const now = value.match(/\s(\d+(?:\.\d{1,2})?)$/)?.[1] ?? ''
        if (price === before) setPrice(now)
        setName(value)
    }

    const submit = event => {
        event.preventDefault()
        if (name.trim() && cents(price) > 0) onAdd({ name: name.trim(), price: cents(price) / 100 })
    }

    return (
        <Modal small title="Misc item" onClose={onClose}>
            <form onSubmit={submit}>
                <Field label="What is it?">
                    <input autoFocus className="product-input" maxLength="100" placeholder="load 50" value={name} onChange={event => changeName(event.target.value)} />
                </Field>
                <Field label="Price (₱)">
                    <input className="product-input" type="number" min="0.01" max="999999" step="0.01" inputMode="decimal" value={price} onChange={event => setPrice(event.target.value)} />
                </Field>
                <button type="submit" className="product-primary-button tt-full" disabled={!name.trim() || cents(price) <= 0}>Add to cart</button>
            </form>
        </Modal>
    )
}
