// Product management page - organized, searchable, and responsive inventory UI
import { useMemo, useState } from 'react'
import { router, usePage } from '@inertiajs/react'
import BarcodeScanner from '../../Components/BarcodeScanner'
import Layout from '../../Components/Layout'
import QuickAdd from '../../Components/QuickAdd'
import StockModal from '../../Components/StockModal'
import ProductForm from './ProductForm'
import { peso, sameBarcode } from '../../lib'

const STATUS = {
    critical: { bg: '#3d1a1a', color: '#f0817d', label: 'Critical' },
    low: { bg: '#3d2e0a', color: '#e8a236', label: 'Low Stock' },
    active: { bg: '#1a3d2a', color: '#7fcfa0', label: 'In Stock' },
}

export default function Products() {
    const { products, categories, store } = usePage().props
    const [editing, setEditing] = useState(null)      // {} = new product
    const [quick, setQuick] = useState(null)          // quick add, may start with a barcode
    const [stocking, setStocking] = useState(null)    // product that gets new stock
    const [search, setSearch] = useState('')
    const [selectedCategory, setSelectedCategory] = useState('all')
    const [stockFilter, setStockFilter] = useState('all')
    const [scannerOpen, setScannerOpen] = useState(false)

    const categoryOptions = useMemo(() => {
        const counts = products.reduce((acc, product) => {
            const key = product.category_id ? String(product.category_id) : 'uncategorized'
            acc[key] = (acc[key] || 0) + 1
            return acc
        }, {})

        return [
            { id: 'all', name: 'All Products', emoji: '🗂️', count: products.length },
            ...categories.map(category => ({
                id: String(category.id),
                name: category.name,
                emoji: category.emoji || '📁',
                count: counts[String(category.id)] || 0,
            })),
            { id: 'uncategorized', name: 'Uncategorized', emoji: '📦', count: counts.uncategorized || 0 },
        ]
    }, [categories, products])

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase()

        return products.filter(product => {
            const categoryKey = product.category_id ? String(product.category_id) : 'uncategorized'
            const matchesCategory = selectedCategory === 'all' || selectedCategory === categoryKey
            const matchesStock = stockFilter === 'all' || (stockFilter === 'nocost' ? product.cost_price === null : product.status === stockFilter)
            const matchesSearch = !term
                || String(product.quick_code) === term
                || [product.name, product.sku, product.barcode, product.aliases, product.category]
                    .some(value => (value || '').toLowerCase().includes(term))

            return matchesCategory && matchesStock && matchesSearch
        })
    }, [products, search, selectedCategory, stockFilter])

    const groupedProducts = useMemo(() => {
        const groups = {}
        filtered.forEach(product => {
            const key = product.category_id ? String(product.category_id) : 'uncategorized'
            const category = categoryOptions.find(option => option.id === key)
            groups[key] ??= { id: key, name: category?.name || product.category || 'Uncategorized', emoji: category?.emoji || '📦', products: [] }
            groups[key].products.push(product)
        })
        return Object.values(groups).sort((a, b) => a.name.localeCompare(b.name))
    }, [categoryOptions, filtered])

    const stockSummary = useMemo(() => ({
        all: products.length,
        critical: products.filter(product => product.status === 'critical').length,
        low: products.filter(product => product.status === 'low').length,
        nocost: products.filter(product => product.cost_price === null).length,
    }), [products])

    // scan = open the product, or start a new one with that barcode
    const handleBarcodeScanned = (barcode) => {
        setScannerOpen(false)
        const product = products.find(item => sameBarcode(item.barcode, barcode)) || products.find(item => sameBarcode(item.sku, barcode))
        if (product) setEditing(product)
        else setQuick({ barcode })
    }

    const resetFilters = () => {
        setSearch('')
        setSelectedCategory('all')
        setStockFilter('all')
    }

    const destroy = (product) => {
        if (confirm(`Delete "${product.name}"? Old sales still show it.`)) router.delete(`/products/${product.id}`, { preserveScroll: true })
    }

    const setAvailable = (product) => router.post(`/products/${product.id}/available`, { is_available: !product.is_available }, { preserveScroll: true, preserveState: true })

    const renderPicture = (product) => (
        <div className="product-emoji">{product.photo_url ? <img src={product.photo_url} alt="" loading="lazy" /> : product.emoji}</div>
    )

    const renderPrice = (product) => (
        <div className="product-price-stack">
            <div className="product-pack-price">{peso(product.unit_price)} <span>/ {product.pieces_per_pack > 1 ? product.pack_unit : product.unit}</span></div>
            {product.has_tingi && <div className="product-tingi-price">{peso(product.tingi_price)} <span>/ {product.unit}</span></div>}
            {product.cost_price === null && <span className="tt-pill tt-pill--gold">No cost yet</span>}
        </div>
    )

    const renderStatus = (product) => {
        const status = STATUS[product.status]
        const label = !product.is_available ? 'Sold out' : product.is_low ? '🔔 Almost out' : !product.track_stock ? 'Not counted' : status.label
        return <span className="product-status-pill" style={{ background: status.bg, color: status.color }}>{label}</span>
    }

    const renderActions = (product) => (
        <div className="product-row-actions">
            <button type="button" onClick={() => setStocking(product)} className="product-icon-button" title="Add stock" aria-label={`Add stock to ${product.name}`}>➕</button>
            <button type="button" onClick={() => setAvailable(product)} className="product-icon-button" title={product.is_available ? 'Mark sold out' : 'Mark available'} aria-label={`${product.is_available ? 'Mark sold out' : 'Mark available'}: ${product.name}`}>{product.is_available ? '🚫' : '✅'}</button>
            <button type="button" onClick={() => setEditing(product)} className="product-icon-button" title="Edit" aria-label={`Edit ${product.name}`}>✏️</button>
            <button type="button" onClick={() => destroy(product)} className="product-icon-button" title="Delete" aria-label={`Delete ${product.name}`}>🗑️</button>
        </div>
    )

    return (
        <Layout wide>
            <section className="products-hero">
                <div>
                    <p className="products-eyebrow">{store.emoji} {store.name}</p>
                    <h1>📦 Products</h1>
                    <p>{products.length} products</p>
                </div>
                <div className="products-hero-actions">
                    <button type="button" onClick={() => setScannerOpen(true)} className="product-secondary-button product-scan-button">📷 Scan Barcode</button>
                    <button type="button" onClick={() => setEditing({})} className="product-secondary-button">＋ Full form</button>
                    <button type="button" onClick={() => setQuick({})} className="product-primary-button">⚡ Quick add</button>
                </div>
            </section>

            <section className="products-toolbar" aria-label="Product search and filters">
                <div className="products-search-wrap">
                    <label htmlFor="product-search">Search products</label>
                    <input
                        id="product-search"
                        type="search"
                        value={search}
                        onChange={event => setSearch(event.target.value)}
                        placeholder="Quick code, name, barcode..."
                        className="product-input"
                    />
                </div>

                <div className="products-filter-grid">
                    <div>
                        <label htmlFor="category-filter">Category</label>
                        <select id="category-filter" value={selectedCategory} onChange={event => setSelectedCategory(event.target.value)} className="product-input">
                            {categoryOptions.map(category => (
                                <option key={category.id} value={category.id}>{category.emoji} {category.name} ({category.count})</option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <label htmlFor="stock-filter">Stock Status</label>
                        <select id="stock-filter" value={stockFilter} onChange={event => setStockFilter(event.target.value)} className="product-input">
                            <option value="all">All stock ({stockSummary.all})</option>
                            <option value="critical">Critical ({stockSummary.critical})</option>
                            <option value="low">Low stock ({stockSummary.low})</option>
                            <option value="nocost">No cost yet ({stockSummary.nocost})</option>
                        </select>
                    </div>
                </div>

                <div className="products-toolbar-actions">
                    <button type="button" onClick={resetFilters} className="product-secondary-button">Reset</button>
                </div>
            </section>

            <section className="products-results-card">
                {groupedProducts.map(group => (
                    <div className="products-category-group" key={group.id}>
                        <div className="products-group-header">
                            <div>
                                <span>{group.emoji}</span>
                                <strong>{group.name}</strong>
                            </div>
                            <em>{group.products.length} items</em>
                        </div>

                        <div className="products-table-wrap">
                            <table className="products-table">
                                <thead>
                                    <tr>{['Code', 'Product', 'Barcode / SKU', 'Price', 'Cost', 'Stock', 'Status', 'Actions'].map(header => <th key={header}>{header}</th>)}</tr>
                                </thead>
                                <tbody>
                                    {group.products.map(product => (
                                        <tr key={product.id}>
                                            <td><b className="tt-gold">{product.quick_code}</b></td>
                                            <td>
                                                <div className="product-name-cell">
                                                    {renderPicture(product)}
                                                    <div>
                                                        <strong>{product.is_favorite && '⭐ '}{product.name}</strong>
                                                        <span>{product.aliases}</span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="product-muted-cell">{product.barcode || product.sku}</td>
                                            <td>{renderPrice(product)}</td>
                                            <td className="product-muted-cell">{product.cost_price === null ? '—' : peso(product.cost_price)}</td>
                                            <td className="product-stock-cell">{product.track_stock ? product.stock_label : '—'}</td>
                                            <td>{renderStatus(product)}</td>
                                            <td>{renderActions(product)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="products-mobile-list">
                            {group.products.map(product => (
                                <article className="product-mobile-card" key={product.id}>
                                    <div className="product-mobile-card-header">
                                        <div className="product-name-cell">
                                            {renderPicture(product)}
                                            <div>
                                                <strong>{product.is_favorite && '⭐ '}{product.name}</strong>
                                                <span>Code {product.quick_code} · {product.barcode || product.sku}</span>
                                            </div>
                                        </div>
                                        {renderActions(product)}
                                    </div>
                                    <div className="product-mobile-details">
                                        <div><span>Price</span>{renderPrice(product)}</div>
                                        <div><span>Stock</span><strong>{product.track_stock ? product.stock_label : 'Not counted'}</strong>{renderStatus(product)}</div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    </div>
                ))}

                {filtered.length === 0 && (
                    <div className="products-empty-state">
                        <div>🔍</div>
                        <h3>No products found</h3>
                        <button type="button" onClick={resetFilters} className="product-secondary-button">Clear filters</button>
                    </div>
                )}
            </section>

            {editing && <ProductForm product={editing} onClose={() => setEditing(null)} />}
            {quick && <QuickAdd start={quick} onClose={() => setQuick(null)} onFullForm={product => { setQuick(null); setEditing(product) }} />}
            {stocking && <StockModal product={stocking} onClose={() => setStocking(null)} />}

            <BarcodeScanner
                open={scannerOpen}
                title="Find Product by Barcode"
                helper="Scan a product to open it, or to add it when it is new."
                onClose={() => setScannerOpen(false)}
                onDetected={handleBarcodeScanned}
            />
        </Layout>
    )
}
