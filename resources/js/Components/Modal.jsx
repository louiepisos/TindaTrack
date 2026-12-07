import { useEffect } from 'react'

// popup window, closes with the X or the Escape key
export default function Modal({ title, onClose, children, small = false, top = false }) {
    useEffect(() => {
        const onKey = event => event.key === 'Escape' && onClose()
        window.addEventListener('keydown', onKey)
        return () => window.removeEventListener('keydown', onKey)
    }, [onClose])

    return (
        <div className={`product-modal-backdrop ${top ? 'tt-modal-top' : ''}`} role="dialog" aria-modal="true" aria-label={title}>
            <div className={`product-modal-card ${small ? 'tt-modal-small' : ''}`}>
                <div className="product-modal-header">
                    <h3>{title}</h3>
                    <button type="button" onClick={onClose} aria-label="Close">✕</button>
                </div>
                {children}
            </div>
        </div>
    )
}

// label + input + error under it
export function Field({ label, hint, error, children }) {
    return (
        <label className="tt-field">
            <span className="product-field-label-row">
                <span className="product-field-label">{label}</span>
                {hint && <span className="product-field-hint">{hint}</span>}
            </span>
            {children}
            {error && <span className="tt-error">{error}</span>}
        </label>
    )
}

export function Switch({ label, hint, checked, onChange }) {
    return (
        <label className="tt-switch">
            <input type="checkbox" checked={checked} onChange={event => onChange(event.target.checked)} />
            <span><b>{label}</b>{hint && <small>{hint}</small>}</span>
        </label>
    )
}
