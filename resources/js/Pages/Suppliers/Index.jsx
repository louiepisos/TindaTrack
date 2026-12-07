import { useState } from 'react'
import { router, useForm, usePage } from '@inertiajs/react'
import Layout from '../../Components/Layout'
import Modal, { Field } from '../../Components/Modal'

// SuppliersPage - nag-manage sa supplier information
// Suppliers kay companies na nag-provide sa products sa store

const FIELDS = [
    { label: 'Supplier Name *', key: 'name', placeholder: 'e.g. ABC Trading', max: 255 },
    { label: 'Contact Person', key: 'contact_person', placeholder: 'Juan Dela Cruz', max: 255 },
    { label: 'Email', key: 'email', placeholder: 'contact@supplier.com', type: 'email', max: 255 },
    { label: 'Phone', key: 'phone', placeholder: '+63 9XX XXX XXXX', type: 'tel', max: 20 },
    { label: 'Address', key: 'address', placeholder: 'Street address', max: 500 },
    { label: 'City', key: 'city', placeholder: 'City name', max: 100 },
    { label: 'Notes', key: 'notes', placeholder: 'Additional notes', max: 1000 },
]

export default function Suppliers() {
    const { suppliers } = usePage().props
    const [showModal, setShowModal] = useState(false)
    const [search, setSearch] = useState('')

    // Filter suppliers based sa search
    const term = search.toLowerCase()
    const filtered = suppliers.filter(s =>
        s.name.toLowerCase().includes(term) || (s.contact_person || '').toLowerCase().includes(term))

    // Delete supplier - confirmation
    const destroy = (id, name) => {
        if (confirm(`Delete "${name}"?`)) router.delete(`/suppliers/${id}`, { preserveScroll: true })
    }

    return (
        <Layout>
            <div className="tt-head">
                <div>
                    <h1>🚚 Suppliers</h1>
                    <p className="tt-muted">{suppliers.length} suppliers, shared by all stores</p>
                </div>
                <button type="button" className="product-primary-button" onClick={() => setShowModal(true)}>＋ Add Supplier</button>
            </div>

            <div className="tt-filters">
                <input type="search" className="product-input" value={search} onChange={event => setSearch(event.target.value)} placeholder="🔍 Search by name or contact" aria-label="Search suppliers" />
            </div>

            <div className="tt-list">
                {!filtered.length && <div className="products-empty-state"><div>🚚</div><h3>No suppliers found</h3></div>}
                {filtered.map(s => (
                    <div className="tt-row" key={s.id}>
                        <div>
                            <strong>{s.name}</strong>
                            <small>{[s.contact_person, s.phone, s.email, s.city].filter(Boolean).join(' · ') || 'No contact details'}</small>
                        </div>
                        <button type="button" className="product-icon-button" aria-label={`Delete ${s.name}`} onClick={() => destroy(s.id, s.name)}>🗑️</button>
                    </div>
                ))}
            </div>

            {showModal && <SupplierModal onClose={() => setShowModal(false)} />}
        </Layout>
    )
}

function SupplierModal({ onClose }) {
    const form = useForm(Object.fromEntries(FIELDS.map(field => [field.key, ''])))

    const submit = event => {
        event.preventDefault()
        form.post('/suppliers', { preserveScroll: true, onSuccess: onClose })
    }

    return (
        <Modal small title="＋ Add Supplier" onClose={onClose}>
            <form onSubmit={submit}>
                {FIELDS.map(field => (
                    <Field key={field.key} label={field.label} error={form.errors[field.key]}>
                        <input className="product-input" type={field.type ?? 'text'} required={field.key === 'name'} maxLength={field.max} placeholder={field.placeholder}
                            value={form.data[field.key]} onChange={event => form.setData(field.key, event.target.value)} />
                    </Field>
                ))}
                <div className="tt-actions">
                    <button type="button" className="product-secondary-button" onClick={onClose}>Cancel</button>
                    <button type="submit" className="product-primary-button" disabled={form.processing}>Save Supplier</button>
                </div>
            </form>
        </Modal>
    )
}
