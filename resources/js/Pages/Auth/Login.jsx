import { useState } from 'react'
import { router, usePage } from '@inertiajs/react'

// LoginPage - a tindera picks her name and types her pin, the owner uses email and password
export default function Login() {
    const { staff, flash } = usePage().props
    const [mode, setMode] = useState(staff.length ? 'tindera' : 'owner')

    return (
        <div className="tt-login">
            <div className="tt-login-box">
                <div className="tt-login-logo">
                    <div>🏪</div>
                    <h1>TindaTrack</h1>
                </div>

                {flash?.error && <div className="barcode-notice barcode-notice--error">{flash.error}</div>}

                <div className="tt-tabs">
                    <button type="button" className={mode === 'tindera' ? 'active' : ''} onClick={() => setMode('tindera')}>Tindera</button>
                    <button type="button" className={mode === 'owner' ? 'active' : ''} onClick={() => setMode('owner')}>Owner</button>
                </div>

                <div className="tt-card">
                    {mode === 'tindera' ? <PinLogin staff={staff} /> : <OwnerLogin />}
                </div>
            </div>
        </div>
    )
}

function PinLogin({ staff }) {
    const [person, setPerson] = useState(null)
    const [pin, setPin] = useState('')
    const [error, setError] = useState('')
    const [busy, setBusy] = useState(false)

    const press = (digit) => {
        if (busy || pin.length >= 4) return
        const next = pin + digit
        setPin(next)
        setError('')
        if (next.length < 4) return

        // send by itself after the 4th number
        setBusy(true)
        router.post('/login/pin', { user_id: person.id, pin: next }, {
            onError: errors => setError(errors.pin || 'Try again.'),
            onFinish: () => { setBusy(false); setPin('') },
        })
    }

    if (!staff.length) {
        return <p className="tt-muted">No staff yet. The owner adds them on the Staff page.</p>
    }

    if (!person) {
        return (
            <>
                <h2>Who are you?</h2>
                <div className="tt-people">
                    {staff.map(item => (
                        <button type="button" key={item.id} onClick={() => setPerson(item)}>
                            <span>{item.emoji}</span>
                            <b>{item.name}</b>
                            <small>{item.store ?? 'No store yet'}</small>
                        </button>
                    ))}
                </div>
            </>
        )
    }

    const onKeyDown = event => {
        if (/^\d$/.test(event.key)) press(event.key)
        if (event.key === 'Backspace') setPin(pin.slice(0, -1))
    }

    return (
        <div onKeyDown={onKeyDown}>
            <h2>Hi {person.name}, type your PIN</h2>
            <div className="tt-pin-dots" aria-label={`${pin.length} of 4 numbers typed`}>
                {[0, 1, 2, 3].map(i => <i key={i} className={i < pin.length ? 'on' : ''} />)}
            </div>
            {error && <p className="tt-error tt-center" role="alert">{error}</p>}
            <div className="tt-pin-pad">
                {['1', '2', '3', '4', '5', '6', '7', '8', '9'].map(digit => (
                    <button type="button" key={digit} autoFocus={digit === '1'} onClick={() => press(digit)}>{digit}</button>
                ))}
                <button type="button" className="tt-pin-small" onClick={() => { setPerson(null); setPin(''); setError('') }}>Back</button>
                <button type="button" onClick={() => press('0')}>0</button>
                <button type="button" className="tt-pin-small" aria-label="Erase" onClick={() => setPin(pin.slice(0, -1))}>⌫</button>
            </div>
        </div>
    )
}

function OwnerLogin() {
    const [form, setForm] = useState({ email: '', password: '', remember: false })
    const [errors, setErrors] = useState({})
    const [busy, setBusy] = useState(false)

    const submit = (event) => {
        event.preventDefault()
        setBusy(true)
        router.post('/login', form, { onError: setErrors, onFinish: () => setBusy(false) })
    }

    return (
        <form onSubmit={submit}>
            <h2>Welcome back 👋</h2>
            <label className="tt-field">
                <span className="product-field-label">Email</span>
                <input name="email" type="email" autoComplete="username" required className="product-input"
                    value={form.email} onChange={event => setForm({ ...form, email: event.target.value })} />
                {errors.email && <span className="tt-error" role="alert">{errors.email}</span>}
            </label>
            <label className="tt-field">
                <span className="product-field-label">Password</span>
                <input name="password" type="password" autoComplete="current-password" required className="product-input"
                    value={form.password} onChange={event => setForm({ ...form, password: event.target.value })} />
                {errors.password && <span className="tt-error" role="alert">{errors.password}</span>}
            </label>
            <label className="tt-check">
                <input type="checkbox" checked={form.remember} onChange={event => setForm({ ...form, remember: event.target.checked })} />
                Stay logged in on this device
            </label>
            <button type="submit" disabled={busy} className="product-primary-button tt-full">{busy ? 'Signing in...' : 'Sign In'}</button>
        </form>
    )
}
