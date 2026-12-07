import { useState } from 'react'
import { useForm, usePage } from '@inertiajs/react'
import Layout from '../../Components/Layout'
import Modal, { Field, Switch } from '../../Components/Modal'

const EMOJIS = ['🏪', '🍲', '🛒', '🍚', '☕', '🥖', '🧺', '🏠']

// add, edit and deactivate stores (a store is never deleted)
export default function Stores() {
    const { allStores } = usePage().props
    const [editing, setEditing] = useState(null)

    return (
        <Layout>
            <div className="tt-head">
                <h1>🏪 Stores</h1>
                <button type="button" className="product-primary-button" onClick={() => setEditing({})}>＋ Add store</button>
            </div>
            <div className="tt-list">
                {allStores.map(store => (
                    <div key={store.id} className={`tt-row ${store.is_active ? '' : 'tt-row--off'}`} style={{ borderLeft: `4px solid ${store.color}` }}>
                        <span className="tt-row-icon">{store.emoji}</span>
                        <div>
                            <strong>{store.name}</strong>
                            <small>{store.products_count} products · {store.staff_count} staff{store.address && ` · ${store.address}`}</small>
                        </div>
                        {!store.is_active && <span className="tt-pill tt-pill--red">Not active</span>}
                        <button type="button" className="product-secondary-button" onClick={() => setEditing(store)}>Edit</button>
                    </div>
                ))}
            </div>
            {editing && <StoreModal store={editing} onClose={() => setEditing(null)} />}
        </Layout>
    )
}

function StoreModal({ store, onClose }) {
    const form = useForm({
        name: store.name ?? '',
        emoji: store.emoji ?? '🏪',
        address: store.address ?? '',
        color: store.color ?? '#e8a236',
        is_active: store.is_active ?? true,
    })

    const submit = event => {
        event.preventDefault()
        const options = { preserveScroll: true, onSuccess: onClose }
        if (store.id) form.put(`/stores/${store.id}`, options)
        else form.post('/stores', options)
    }

    return (
        <Modal small title={store.id ? 'Edit store' : 'Add store'} onClose={onClose}>
            <form onSubmit={submit}>
                <Field label="Name" error={form.errors.name}>
                    <input autoFocus required maxLength="100" className="product-input" value={form.data.name} onChange={event => form.setData('name', event.target.value)} />
                </Field>
                <div className="tt-field">
                    <span className="product-field-label">Icon</span>
                    <div className="product-emoji-grid">
                        {EMOJIS.map(emoji => <button type="button" key={emoji} className={form.data.emoji === emoji ? 'active' : ''} onClick={() => form.setData('emoji', emoji)}>{emoji}</button>)}
                    </div>
                </div>
                <Field label="Address" hint="optional" error={form.errors.address}>
                    <input maxLength="255" className="product-input" value={form.data.address} onChange={event => form.setData('address', event.target.value)} />
                </Field>
                <Field label="Color" error={form.errors.color}>
                    <input type="color" className="product-input" value={form.data.color} onChange={event => form.setData('color', event.target.value)} />
                </Field>
                {store.id && (
                    <Switch label="Active" hint="Off: nobody can sell in this store. Its records stay." checked={form.data.is_active} onChange={value => form.setData('is_active', value)} />
                )}
                {form.errors.is_active && <p className="tt-error">{form.errors.is_active}</p>}
                <div className="tt-actions">
                    <button type="button" className="product-secondary-button" onClick={onClose}>Cancel</button>
                    <button type="submit" className="product-primary-button" disabled={form.processing}>Save</button>
                </div>
            </form>
        </Modal>
    )
}
