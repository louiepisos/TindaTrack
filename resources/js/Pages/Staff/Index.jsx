import { useState } from 'react'
import { useForm, usePage } from '@inertiajs/react'
import Layout from '../../Components/Layout'
import Modal, { Field, Switch } from '../../Components/Modal'

// the owner adds tinderas, sets their store and pin, and deactivates them
export default function Staff() {
    const { staff } = usePage().props
    const [editing, setEditing] = useState(null)

    return (
        <Layout>
            <div className="tt-head">
                <div>
                    <h1>👥 Staff</h1>
                    <p className="tt-muted">They log in with their name and a 4-digit PIN.</p>
                </div>
                <button type="button" className="product-primary-button" onClick={() => setEditing({})}>＋ Add tindera</button>
            </div>
            <div className="tt-list">
                {!staff.length && <div className="products-empty-state"><div>👥</div><h3>No staff yet</h3></div>}
                {staff.map(person => (
                    <div key={person.id} className={`tt-row ${person.is_active ? '' : 'tt-row--off'}`}>
                        <span className="tt-row-icon">👤</span>
                        <div>
                            <strong>{person.name}</strong>
                            <small>{person.store ?? 'No store yet, can not sell'} · {person.last_seen ? `last active ${person.last_seen}` : 'never logged in'}</small>
                        </div>
                        {!person.is_active && <span className="tt-pill tt-pill--red">Not active</span>}
                        <button type="button" className="product-secondary-button" onClick={() => setEditing(person)}>Edit</button>
                    </div>
                ))}
            </div>

            <AccountForm />
            {editing && <StaffModal person={editing} onClose={() => setEditing(null)} />}
        </Layout>
    )
}

function StaffModal({ person, onClose }) {
    const { stores, store } = usePage().props
    const form = useForm({
        name: person.name ?? '',
        store_id: person.id ? person.store_id ?? '' : store?.id ?? '',
        pin: '',
        is_active: person.is_active ?? true,
    })

    const submit = event => {
        event.preventDefault()
        const options = { preserveScroll: true, onSuccess: onClose }
        if (person.id) form.put(`/staff/${person.id}`, options)
        else form.post('/staff', options)
    }

    // her store may be a deactivated one that is not in the list
    const hidden = person.store_id && !stores.some(item => item.id === person.store_id)

    return (
        <Modal small title={person.id ? `Edit ${person.name}` : 'Add tindera'} onClose={onClose}>
            <form onSubmit={submit}>
                <Field label="Name" error={form.errors.name}>
                    <input autoFocus required maxLength="100" className="product-input" value={form.data.name} onChange={event => form.setData('name', event.target.value)} />
                </Field>
                <Field label="Store" error={form.errors.store_id}>
                    <select className="product-input" value={form.data.store_id} onChange={event => form.setData('store_id', event.target.value)}>
                        <option value="">No store yet</option>
                        {hidden && <option value={person.store_id}>{person.store}</option>}
                        {stores.map(item => <option key={item.id} value={item.id}>{item.emoji} {item.name}</option>)}
                    </select>
                </Field>
                <Field label="PIN" hint={person.has_pin ? 'empty = keep the old PIN' : '4 numbers'} error={form.errors.pin}>
                    <input className="product-input" inputMode="numeric" pattern="\d{4}" maxLength="4" title="4 numbers" autoComplete="off" required={!person.has_pin}
                        value={form.data.pin} onChange={event => form.setData('pin', event.target.value.replace(/\D/g, ''))} />
                </Field>
                {person.id && (
                    <Switch label="Active" hint="Off: she is logged out and can not log in. Her sales stay." checked={form.data.is_active} onChange={value => form.setData('is_active', value)} />
                )}
                <div className="tt-actions">
                    <button type="button" className="product-secondary-button" onClick={onClose}>Cancel</button>
                    <button type="submit" className="product-primary-button" disabled={form.processing}>Save</button>
                </div>
            </form>
        </Modal>
    )
}

// the owner's own name, email and password
function AccountForm() {
    const { auth } = usePage().props
    const form = useForm({ name: auth.user.name, email: auth.user.email, current_password: '', password: '', password_confirmation: '' })

    const submit = event => {
        event.preventDefault()
        form.put('/account', {
            preserveScroll: true,
            onSuccess: () => form.setData(data => ({ ...data, current_password: '', password: '', password_confirmation: '' })),
        })
    }
    const input = (name, label, type, extra = {}) => (
        <Field label={label} hint={extra.hint} error={form.errors[name]}>
            <input className="product-input" type={type} required={extra.required} minLength={extra.minLength} autoComplete={extra.autoComplete}
                value={form.data[name]} onChange={event => form.setData(name, event.target.value)} />
        </Field>
    )

    return (
        <form className="tt-card dash-section" style={{ marginTop: 24 }} onSubmit={submit}>
            <h2>My account (owner)</h2>
            <div className="tt-two">
                {input('name', 'Name', 'text', { required: true })}
                {input('email', 'Email', 'email', { required: true, autoComplete: 'username' })}
                {input('password', 'New password', 'password', { hint: 'empty = keep the old one', minLength: 8, autoComplete: 'new-password' })}
                {input('password_confirmation', 'New password again', 'password', { autoComplete: 'new-password' })}
                {input('current_password', 'Password you use now', 'password', { required: true, autoComplete: 'current-password' })}
            </div>
            <div className="tt-actions"><button type="submit" className="product-primary-button" disabled={form.processing}>Save my account</button></div>
        </form>
    )
}
