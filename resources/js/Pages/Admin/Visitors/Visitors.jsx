import AdminLayout from '@/Layouts/AdminLayout.jsx';
import { formatMonth, formatTime, number } from '@/visitorFormat.js';

const Head = ({ names, right }) => (
    <thead><tr>{names.map((name, index) => (
        <th key={name} scope="col" className={`py-2 pr-4 font-semibold text-gray-900 ${index >= right ? 'text-right' : ''}`}>{name}</th>
    ))}</tr></thead>
);
const Number = ({ children }) => <td className="py-2 pr-4 text-right tabular-nums text-gray-700">{children}</td>;

export default function Visitors({ visitors, filters, tags, totals }) {
    return <AdminLayout>
        <div className="flex flex-col gap-6">
            <section className="rounded-lg bg-white p-6 shadow-sm">
                <h1 className="text-xl font-semibold text-gray-900">Visitors</h1>
                <p className="mt-1 max-w-3xl text-sm text-gray-600">Only visitors who came by a link with a tag and accepted that the shop follows their visits. One person in two browsers, for example in Instagram and in Safari, is two visitors here. All visits together are under Analytics.</p>
                <form method="get" className="my-5 flex flex-wrap gap-3 text-sm">
                    <select name="tag" aria-label="Tag" defaultValue={filters.tag ?? ''} className="max-w-full rounded border-gray-300 text-sm">
                        <option value="">All tags</option>
                        {/* A tag from Analytics may have no visitors here */}
                        {[...new Set([...tags, ...(filters.tag ? [filters.tag] : [])])].map(tag => <option key={tag}>{tag}</option>)}
                    </select>
                    <select name="show" aria-label="Show" defaultValue={filters.show ?? ''} className="max-w-full rounded border-gray-300 text-sm">
                        <option value="">All visitors</option>
                        <option value="ordered">Only those who ordered</option>
                        <option value="left">Added to cart, but did not order</option>
                    </select>
                    <button className="rounded bg-indigo-600 px-4 py-2 font-semibold text-white hover:bg-indigo-500">Filter</button>
                    <a href="/admin/visitors" className="px-2 py-2 text-indigo-700">Reset</a>
                </form>
                {visitors.data.length === 0 ? <p className="py-4 text-sm text-gray-500">No visitors found.</p> : <div className="overflow-x-auto">
                    <table aria-label="Visitors" className="w-full text-left text-sm">
                        <Head names={['Visitor', 'First came by', 'Orders', 'Last seen', 'Visits', 'Added to cart']} right={4}/>
                        <tbody>{visitors.data.map(visitor => (
                            <tr key={visitor.id} className="border-t border-gray-200 align-top">
                                <td className="py-2 pr-4"><a className="font-semibold text-indigo-700" href={`/admin/visitors/${visitor.id}`}>{visitor.label}</a></td>
                                <td className="py-2 pr-4 text-gray-900">{visitor.place}{visitor.tag && <span className="block text-gray-600">{visitor.tag}</span>}</td>
                                <td className="py-2 pr-4 text-gray-700">{visitor.orders.length === 0 ? 'None' : visitor.orders.map(order => (
                                    <span key={order.id} className="block whitespace-nowrap"><a className="text-indigo-700" href={`/admin/orders/${order.id}`}>{order.number}</a>, {number(order.price)} RSD</span>
                                ))}</td>
                                <td className="whitespace-nowrap py-2 pr-4 text-gray-700">{formatTime(visitor.last_seen)}</td>
                                <Number>{number(visitor.visits)}</Number>
                                <Number>{number(visitor.added)}</Number>
                            </tr>
                        ))}</tbody>
                    </table>
                </div>}
                <div className="mt-5 flex justify-between text-sm">
                    {visitors.prev_page_url ? <a href={visitors.prev_page_url}>Previous</a> : <span/>}
                    <span>Page {visitors.current_page} / {visitors.last_page}</span>
                    {visitors.next_page_url ? <a href={visitors.next_page_url}>Next</a> : <span/>}
                </div>
            </section>

            <section className="rounded-lg bg-white p-6 shadow-sm">
                <h2 className="text-base font-semibold text-gray-900">All visitors together</h2>
                <p className="mb-4 mt-1 max-w-3xl text-sm text-gray-600">By the month and the link of the first visit. When a visitor takes the consent back, and in any case after 12 months, the history is deleted from the list above, but its numbers stay here.</p>
                {totals.length === 0 ? <p className="text-sm text-gray-500">No visitors yet.</p> : <div className="overflow-x-auto">
                    <table aria-label="All visitors together" className="w-full text-left text-sm">
                        <Head names={['Month', 'First came by', 'Visitors', 'Ordered', 'Added to cart', 'Visits', 'Days to order']} right={2}/>
                        <tbody>{totals.map(row => (
                            <tr key={`${row.month}|${row.source}|${row.campaign}`} className="border-t border-gray-200 align-top">
                                <td className="whitespace-nowrap py-2 pr-4 text-gray-900">{formatMonth(row.month)}</td>
                                <td className="py-2 pr-4 text-gray-900">{row.place}{row.campaign && <span className="block text-gray-600">{row.campaign}</span>}</td>
                                <Number>{number(row.visitors)}</Number>
                                <Number>{number(row.ordered)}</Number>
                                <Number>{number(row.added)}</Number>
                                <Number>{number(row.visits)}</Number>
                                <Number>{row.ordered > 0 ? number(Math.round(row.days_to_order / row.ordered * 10) / 10) : '-'}</Number>
                            </tr>
                        ))}</tbody>
                    </table>
                </div>}
                <p className="mt-4 text-sm text-gray-600">“Ordered” and “Added to cart” are numbers of visitors. “Days to order” is the average from the first visit to the first order.</p>
            </section>
        </div>
    </AdminLayout>;
}
