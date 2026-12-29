import { router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout.jsx';
import { formatTime, number } from '@/visitorFormat.js';

const errors = {
    network: 'no answer from the server', server: 'error on the server', too_many: 'too many orders',
    unavailable: 'a product is no longer for sale', invalid: 'details not accepted'
};
const by = ({ place, tag, ad, detail }) => [detail ? `${place} (${detail})` : place, tag && `tag ${tag}`, ad && `ad ${ad}`].filter(Boolean).join(', ');

const texts = {
    visit: event => `Came by: ${by(event)}`,
    view_product: ({ product }) => `Opened the product ${product ?? 'that no longer exists'}`,
    add_to_cart: ({ product, detail }) => `Added to cart ${product ?? 'a product that no longer exists'}${detail === 'card' ? ', from a product card' : ''}`,
    view_cart: () => 'Opened the cart',
    begin_checkout: () => 'Opened the checkout',
    checkout_error: ({ detail }) => `The order was not sent: ${errors[detail] ?? detail}`,
    order: ({ order }) => <>Ordered <a className="font-semibold text-indigo-700" href={`/admin/orders/${order.id}`}>{order.number}</a>, {number(order.price)} RSD</>
};

export default function Visitor({ visitor, events }) {
    const remove = () => {
        if (window.confirm(`Delete the history of visitor ${visitor.label}? Its numbers stay in the totals and its orders stay as they are. This cannot be undone.`)) {
            router.delete(route('admin.visitors.delete', visitor.id));
        }
    };

    return <AdminLayout>
        <div className="rounded-lg bg-white p-6 shadow-sm">
            <a href="/admin/visitors" className="text-sm text-indigo-700">← All visitors</a>
            <h1 className="mt-3 text-xl font-semibold text-gray-900">Visitor {visitor.label}</h1>
            <p className="mt-1 max-w-3xl text-sm text-gray-600">Everything from the moment when the visitor accepted, in order. Visits before that are only in the totals under Analytics.</p>
            <table aria-label="History" className="mt-4 w-full text-left text-sm">
                <thead><tr><th scope="col" className="py-2 pr-4 font-semibold text-gray-900">When</th><th scope="col" className="py-2 font-semibold text-gray-900">What</th></tr></thead>
                <tbody>{events.map(event => (
                    <tr key={event.id} className={`border-t align-top ${event.event === 'visit' ? 'border-gray-400' : 'border-gray-200'}`}>
                        <td className="whitespace-nowrap py-2 pr-4 tabular-nums text-gray-600">{formatTime(event.created_at)}</td>
                        <td className={`break-words py-2 text-gray-900 ${event.event === 'visit' ? 'font-semibold' : ''}`}>{texts[event.event]?.(event) ?? event.event}</td>
                    </tr>
                ))}</tbody>
            </table>
            <button type="button" onClick={remove} className="mt-6 text-sm font-medium text-red-600 hover:text-red-900">Delete history</button>
        </div>
    </AdminLayout>;
}
