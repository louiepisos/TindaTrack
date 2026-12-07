import { useEffect, useState } from 'react'
import { Link, router, usePage } from '@inertiajs/react'

const OWNER_PAGES = [
    { path: '/dashboard', icon: '📊', label: 'Dashboard' },
    { path: '/pos', icon: '🛒', label: 'Sell' },
    { path: '/products', icon: '📦', label: 'Products' },
    { path: '/sales', icon: '🧾', label: 'Sales' },
    { path: '/utang', icon: '📋', label: 'Utang' },
    { path: '/suppliers', icon: '🚚', label: 'Suppliers' },
    { path: '/stores', icon: '🏪', label: 'Stores' },
    { path: '/staff', icon: '👥', label: 'Staff' },
]
const TINDERA_PAGES = OWNER_PAGES.filter(page => ['/pos', '/sales', '/utang'].includes(page.path))

// the top bar, menu and messages of every page after login
export default function Layout({ children, wide = false }) {
    const { auth, store, stores, flash } = usePage().props
    const { url } = usePage()
    const [message, setMessage] = useState(null)

    // flash is a new object after every visit
    useEffect(() => {
        const next = flash?.error ? { type: 'error', text: flash.error }
            : flash?.success ? { type: 'success', text: flash.success } : null
        setMessage(next)
        if (!next) return undefined
        const timer = setTimeout(() => setMessage(null), 8000)
        return () => clearTimeout(timer)
    }, [flash])

    const pages = auth.user.is_owner ? OWNER_PAGES : TINDERA_PAGES

    return (
        <div className="tt-page">
            <header className="tt-topbar">
                <div className="tt-topbar-row">
                    <span className="tt-brand">🏪 <b>TindaTrack</b></span>
                    {auth.user.is_owner && stores.length > 1 ? (
                        <select
                            className="tt-store-select"
                            aria-label="Store"
                            value={store?.id ?? ''}
                            onChange={event => router.post(`/stores/${event.target.value}/switch`)}
                        >
                            {stores.map(item => <option key={item.id} value={item.id}>{item.emoji} {item.name}</option>)}
                        </select>
                    ) : store && <span className="tt-store-name">{store.emoji} {store.name}</span>}
                    <button type="button" className="tt-logout" onClick={() => router.post('/logout')} title="Log out">
                        <span>{auth.user.name}</span> ↩
                    </button>
                </div>
                <nav className="tt-nav" aria-label="Menu">
                    {pages.map(page => (
                        <Link key={page.path} href={page.path} className={url.split('?')[0] === page.path ? 'active' : ''}>
                            <span>{page.icon}</span>{page.label}
                        </Link>
                    ))}
                </nav>
            </header>

            <main className={wide ? 'tt-main tt-main--wide' : 'tt-main'}>{children}</main>

            {message && (
                <button type="button" className={`tt-toast tt-toast--${message.type}`} role="status" onClick={() => setMessage(null)}>
                    {message.text}
                </button>
            )}
        </div>
    )
}
