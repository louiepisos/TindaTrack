import { useEffect, useState } from 'react'
import { useForm, usePage } from '@inertiajs/react'
import BarcodeScanner from '../../Components/BarcodeScanner'
import Modal, { Field, Switch } from '../../Components/Modal'
import { peso, shrinkPhoto } from '../../lib'

const EMOJIS = ['📦', '🧃', '☕', '🍫', '🍜', '🥛', '🧴', '🥫', '🧂', '🍬', '🍪', '🧻', '🪥', '🧼', '🫙', '🐟', '🍵', '🍟', '🚬', '🍚', '🍲', '🍗', '🥚', '🍞']

const MODES = [
    { value: 'one', label: '🍬 One by one', desc: 'One price, each item is sold whole (noodles, soap, one candy, one serving)' },
    { value: 'both', label: '🔀 Pack and tingi', desc: 'Sell the whole pack or 1 piece (cigarettes, Milo sachets)' },
]

const round = (value, digits = 2) => Number(Number(value).toFixed(digits))

// add or edit one product. product = {} for a new one
export default function ProductForm({ product, notice, onClose }) {
    const { categories, suppliers } = usePage().props
    const isNew = !product.id
    const perPack = product.pieces_per_pack ?? 1

    const [mode, setMode] = useState(perPack > 1 ? 'both' : 'one')
    // stock is saved in pieces, but easier to type as packs + loose pieces
    const [packs, setPacks] = useState(perPack > 1 ? Math.floor(product.stock / perPack) : 0)
    const [loose, setLoose] = useState(perPack > 1 ? product.stock % perPack : product.stock ?? '')
    const [markup, setMarkup] = useState(30)
    const [bulk, setBulk] = useState({ paid: '', pieces: '' })
    const [preview, setPreview] = useState(product.photo_url ?? null)
    const [photoError, setPhotoError] = useState('')
    const [scannerOpen, setScannerOpen] = useState(false)

    const form = useForm({
        name: product.name ?? '',
        barcode: product.barcode ?? '',
        sku: product.sku ?? '',
        quick_code: product.quick_code ?? '',
        aliases: product.aliases ?? '',
        description: product.description ?? '',
        emoji: product.emoji ?? '📦',
        category_id: product.category_id ?? '',
        supplier_id: product.supplier_id ?? '',
        cost_price: product.cost_price ?? '',
        unit_price: product.unit_price ?? '',
        tingi_price: product.tingi_price ?? '',
        pieces_per_pack: perPack > 1 ? perPack : '',
        restock_threshold: product.threshold ?? 10,
        unit: product.unit ?? 'pcs',
        pack_unit: product.pack_unit ?? 'pack',
        scan_as: product.scan_as ?? 'ask',
        track_stock: product.track_stock ?? true,
        is_available: product.is_available ?? true,
        is_favorite: product.is_favorite ?? false,
        photo: null,
        remove_photo: false,
    })
    const { data, setData, errors } = form

    useEffect(() => () => { if (preview?.startsWith('blob:')) URL.revokeObjectURL(preview) }, [preview])

    const both = mode === 'both'
    const pieces = both ? Math.max(1, Number(data.pieces_per_pack || 1)) : 1
    const cost = Number(data.cost_price || 0)
    const suggestedPack = round(cost * (1 + markup / 100))
    const suggestedTingi = round(cost / pieces * (1 + markup / 100))

    const choosePhoto = async event => {
        const file = event.target.files[0]
        event.target.value = ''
        if (!file) return
        try {
            const photo = await shrinkPhoto(file)
            setData(current => ({ ...current, photo, remove_photo: false }))
            setPreview(URL.createObjectURL(photo))
            setPhotoError('')
        } catch {
            setPhotoError('That file is not a photo this browser can open.')
        }
    }

    const removePhoto = () => {
        setData(current => ({ ...current, photo: null, remove_photo: true }))
        setPreview(null)
    }

    const submit = event => {
        event.preventDefault()
        form.transform(values => ({
            ...values,
            pieces_per_pack: pieces,
            tingi_price: both ? values.tingi_price : '',
            stock_quantity: (both ? Number(packs || 0) * pieces : 0) + Number(loose || 0),
            // the server only adds the difference, so sales made meanwhile are kept
            ...(isNew ? {} : { stock_was: product.stock, _method: 'put' }),
        }))
        form.post(isNew ? '/products' : `/products/${product.id}`, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: onClose,
        })
    }

    const input = (name, label, props = {}) => {
        const { hint, ...rest } = props
        return (
            <Field label={label} hint={hint} error={errors[name]}>
                <input className="product-input" value={data[name]} onChange={event => setData(name, event.target.value)} {...rest} />
            </Field>
        )
    }
    const money = { type: 'number', min: '0.01', step: '0.01', inputMode: 'decimal', required: true, placeholder: '0.00' }

    return (
        <Modal title={isNew ? '＋ Add Product' : `✏️ ${product.name}`} onClose={onClose}>
            {notice && <div className="barcode-notice barcode-notice--error">{notice}</div>}
            <form onSubmit={submit}>
                <div className="product-form-grid">
                    {input('name', 'Product name *', { required: true, maxLength: 255, placeholder: 'e.g. Maxx Candy' })}
                    <Field label="Barcode" error={errors.barcode}>
                        <span className="barcode-input-row">
                            <input className="product-input" maxLength="100" value={data.barcode} onChange={event => setData('barcode', event.target.value)}
                                onKeyDown={event => event.key === 'Enter' && event.preventDefault()} placeholder="Scan or type" />
                            <button type="button" onClick={() => setScannerOpen(true)} className="product-secondary-button product-scan-button">📷 Scan</button>
                        </span>
                    </Field>
                    {input('quick_code', 'Quick code', { type: 'number', min: '1', max: '99999', step: '1', hint: 'type this number in the POS', placeholder: 'next free number' })}
                    {input('aliases', 'Other names', { maxLength: 255, hint: 'also found by these words', placeholder: 'e.g. yosi, sigarilyo' })}
                </div>

                <div className="product-form-section">
                    <div className="product-field-label-row"><span className="product-field-label">Photo or icon</span></div>
                    <div className="pf-photo">
                        <div className="pf-preview">{preview ? <img src={preview} alt="Product" /> : data.emoji}</div>
                        <label className="product-secondary-button">📷 {preview ? 'Change photo' : 'Add photo'}<input type="file" accept="image/*" onChange={choosePhoto} hidden /></label>
                        {preview && <button type="button" className="product-secondary-button" onClick={removePhoto}>Remove photo</button>}
                    </div>
                    {(photoError || errors.photo) && <p className="tt-error">{photoError || errors.photo}</p>}
                    {!preview && (
                        <div className="product-emoji-grid">
                            {EMOJIS.map(emoji => <button key={emoji} type="button" onClick={() => setData('emoji', emoji)} className={data.emoji === emoji ? 'active' : ''}>{emoji}</button>)}
                        </div>
                    )}
                </div>

                <div className="product-form-section">
                    <div className="product-field-label-row"><span className="product-field-label">How do you sell it? *</span></div>
                    <div className="product-selling-modes">
                        {MODES.map(item => (
                            <button key={item.value} type="button" onClick={() => setMode(item.value)} className={both === (item.value === 'both') ? 'active' : ''}>
                                <span>{item.label}</span><small>{item.desc}</small>
                            </button>
                        ))}
                    </div>
                </div>

                <div className="product-form-grid">
                    {both && input('pieces_per_pack', 'Pieces in one pack *', { type: 'number', min: '2', max: '10000', step: '1', inputMode: 'numeric', required: true, placeholder: '20' })}
                    {both && input('pack_unit', 'Pack is called', { maxLength: 30, placeholder: 'pack, box, ream' })}
                    {input('unit', both ? 'One piece is called' : 'Unit', { maxLength: 30, placeholder: both ? 'stick, sachet' : 'pcs, serving, bottle' })}
                    {input('cost_price', both ? 'Cost of one pack (₱) *' : 'Cost of ONE item (₱) *', { ...money, min: '0', step: '0.0001', hint: 'what you paid' })}
                    {input('unit_price', both ? 'Price of one pack (₱) *' : 'Price (₱) *', money)}
                    {both && input('tingi_price', 'Tingi price, 1 piece (₱) *', money)}
                </div>

                {!both && (
                    <details className="pf-bulk">
                        <summary>Bought many at once? Compute the cost of one</summary>
                        <div>
                            I paid ₱<input className="product-input" type="number" min="0" step="0.01" aria-label="Total paid" value={bulk.paid} onChange={event => setBulk({ ...bulk, paid: event.target.value })} />
                            for <input className="product-input" type="number" min="1" step="1" aria-label="Number of items" value={bulk.pieces} onChange={event => setBulk({ ...bulk, pieces: event.target.value })} /> items
                            <button type="button" className="product-secondary-button" disabled={!(bulk.paid > 0 && bulk.pieces > 0)} onClick={() => setData('cost_price', round(bulk.paid / bulk.pieces, 4))}>Use {bulk.paid > 0 && bulk.pieces > 0 && peso(bulk.paid / bulk.pieces)}</button>
                        </div>
                    </details>
                )}

                {cost > 0 && (
                    <div className="product-price-helper">
                        <label htmlFor="markup">Suggested price with {markup}% added</label>
                        <input id="markup" type="range" min="5" max="200" step="5" value={markup} onChange={event => setMarkup(Number(event.target.value))} />
                        <div className="product-price-suggestions">
                            <div><span>{both ? 'Pack' : 'Price'}</span><strong>{peso(suggestedPack)}</strong><button type="button" onClick={() => setData('unit_price', suggestedPack)}>Use</button></div>
                            {both && <div><span>Tingi</span><strong>{peso(suggestedTingi)}</strong><button type="button" onClick={() => setData('tingi_price', suggestedTingi)}>Use</button></div>}
                        </div>
                        <Profit label={both ? 'one pack' : 'one item'} price={data.unit_price} cost={cost} />
                        {both && <Profit label="one piece" price={data.tingi_price} cost={cost / pieces} />}
                    </div>
                )}

                <div className="product-form-section pf-switches">
                    <Switch label="Count the stock" hint="Turn off for food like rice" checked={data.track_stock} onChange={value => setData('track_stock', value)} />
                    <Switch label="Available" hint="Off = sold out, can not be sold" checked={data.is_available} onChange={value => setData('is_available', value)} />
                    <Switch label="⭐ Favorite" hint="Shown first in the POS" checked={data.is_favorite} onChange={value => setData('is_favorite', value)} />
                </div>

                <div className="product-form-grid">
                    {data.track_stock && both && (
                        <Field label={`Stock: full ${data.pack_unit || 'pack'}s`}>
                            <input className="product-input" type="number" min="0" step="1" inputMode="numeric" value={packs} onChange={event => setPacks(event.target.value)} />
                        </Field>
                    )}
                    {data.track_stock && (
                        <Field label={both ? `Stock: loose ${data.unit || 'pieces'}` : `Stock (${data.unit || 'pcs'}) *`} error={errors.stock_quantity}>
                            <input className="product-input" type="number" min="0" step="1" inputMode="numeric" required={!both} value={loose} onChange={event => setLoose(event.target.value)} />
                        </Field>
                    )}
                    {data.track_stock && input('restock_threshold', 'Warn when stock is at', { type: 'number', min: '0', step: '1', inputMode: 'numeric', hint: both ? `in ${data.unit || 'pieces'}, not packs` : undefined })}
                    {both && (
                        <Field label="Scanning the barcode adds" error={errors.scan_as}>
                            <select className="product-input" value={data.scan_as} onChange={event => setData('scan_as', event.target.value)}>
                                <option value="ask">Ask every time</option>
                                <option value="pack">One {data.pack_unit || 'pack'}</option>
                                <option value="tingi">One piece (tingi)</option>
                            </select>
                        </Field>
                    )}
                    <Field label="Category" error={errors.category_id}>
                        <select className="product-input" value={data.category_id} onChange={event => setData('category_id', event.target.value)}>
                            <option value="">No category</option>
                            {categories.map(category => <option key={category.id} value={category.id}>{category.emoji} {category.name}</option>)}
                        </select>
                    </Field>
                    <Field label="Supplier" error={errors.supplier_id}>
                        <select className="product-input" value={data.supplier_id} onChange={event => setData('supplier_id', event.target.value)}>
                            <option value="">No supplier</option>
                            {suppliers.map(supplier => <option key={supplier.id} value={supplier.id}>{supplier.name}</option>)}
                        </select>
                    </Field>
                    {input('sku', 'SKU', { maxLength: 100, hint: 'your own code, empty = made for you' })}
                    {input('description', 'Notes', { maxLength: 1000 })}
                </div>

                {Object.keys(errors).length > 0 && <p className="tt-error" role="alert">Not saved yet. {Object.values(errors)[0]}</p>}
                <div className="product-modal-actions">
                    <button type="button" onClick={onClose} className="product-secondary-button">Cancel</button>
                    <button type="submit" disabled={form.processing} className="product-primary-button">{form.processing ? 'Saving...' : '💾 Save Product'}</button>
                </div>
            </form>

            <BarcodeScanner
                open={scannerOpen}
                title="Scan Product Barcode"
                helper="Align the barcode to fill in the form."
                onClose={() => setScannerOpen(false)}
                onDetected={code => { setData('barcode', code); setScannerOpen(false) }}
            />
        </Modal>
    )
}

function Profit({ label, price, cost }) {
    if (!(price > 0)) return null
    const profit = price - cost
    return <div className={profit < 0 ? 'tt-red' : 'tt-green'}>{profit < 0 ? 'Loss' : 'Profit'} on {label}: {peso(Math.abs(profit))}</div>
}
