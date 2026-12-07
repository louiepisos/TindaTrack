import { Link, router, usePage } from '@inertiajs/react'
import Layout from '../Components/Layout'
import { peso } from '../lib'

// the owner's view of today
export default function Dashboard() {
    const { date, stores_today: stores, all, lowCount, lowStock, staff, auth } = usePage().props

    return (
        <Layout>
            <div className="tt-head">
                <div>
                    <h1>Today 📊</h1>
                    <p className="tt-muted">{date} · Hi {auth.user.name}</p>
                </div>
                <button type="button" className="product-secondary-button" onClick={() => router.reload()}>↻ Refresh</button>
            </div>

            <div className="tt-stats">
                <div className="tt-stat"><span>Sales, all stores</span><b className="tt-gold">{peso(all.total)}</b><small>{all.sales} sale{all.sales === 1 ? '' : 's'}</small></div>
                <div className="tt-stat"><span>Profit</span><b className={all.profit < 0 ? 'tt-red' : 'tt-green'}>{peso(all.profit)}</b><small>sales minus cost</small></div>
                <div className="tt-stat"><span>Sold as utang</span><b className="tt-red">{peso(all.utang)}</b><small>part of the sales</small></div>
                <div className="tt-stat"><span>Utang payments received</span><b className="tt-blue">{peso(all.utang_paid)}</b><small>also for older utang</small></div>
            </div>

            <section className="tt-card dash-section">
                <h2>Per store</h2>
                <div className="dash-stores">
                    {stores.map(store => (
                        <div key={store.id} className="dash-store" style={{ borderLeftColor: store.color }}>
                            <strong>{store.emoji} {store.name}</strong>
                            <dl>
                                <dt>Sales ({store.sales})</dt><dd className="tt-gold">{peso(store.total)}</dd>
                                <dt>Profit</dt><dd className={store.profit < 0 ? 'tt-red' : 'tt-green'}>{peso(store.profit)}</dd>
                                <dt>Sold as utang</dt><dd>{peso(store.utang)}</dd>
                                <dt>Utang payments</dt><dd>{peso(store.utang_paid)}</dd>
                            </dl>
                        </div>
                    ))}
                </div>
            </section>

            <div className="dash-two">
                <section className="tt-card">
                    <h2>Low stock ({lowCount})</h2>
                    {!lowStock.length && <p className="tt-muted">Nothing is running low.</p>}
                    <ul className="dash-list">
                        {lowStock.map(product => (
                            <li key={product.id}>
                                <span>{product.emoji}</span>
                                <div><strong>{product.name}</strong><small>{product.store}</small></div>
                                <em className={`tt-pill tt-pill--${product.status === 'critical' ? 'red' : 'gold'}`}>{product.stock}</em>
                            </li>
                        ))}
                    </ul>
                    {lowCount > lowStock.length && <p className="tt-muted">and {lowCount - lowStock.length} more on the <Link href="/products" className="tt-gold">Products page</Link></p>}
                </section>

                <section className="tt-card">
                    <h2>Staff</h2>
                    {!staff.length && <p className="tt-muted">No staff yet. <Link href="/staff" className="tt-gold">Add a tindera</Link></p>}
                    <ul className="dash-list">
                        {staff.map(person => (
                            <li key={person.id}>
                                <span className={person.online ? 'dash-dot dash-dot--on' : 'dash-dot'} />
                                <div><strong>{person.name}</strong><small>{person.store} · {person.online ? 'Active now' : person.last_seen}</small></div>
                                <em>{peso(person.total)}<small>{person.sales} sale{person.sales === 1 ? '' : 's'} today</small></em>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </Layout>
    )
}
