import Layout from '../Components/Layout'

// a tindera without a store, or whose store was deactivated
export default function NoStore() {
    return (
        <Layout>
            <div className="products-empty-state">
                <div>🏪</div>
                <h3>You have no store yet</h3>
                <p>Ask the owner to set your store on the Staff page, then open this page again.</p>
            </div>
        </Layout>
    )
}
