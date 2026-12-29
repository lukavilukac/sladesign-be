import OrderHistory from '@/Components/OrderHistory.jsx';
import AdminLayout from "@/Layouts/AdminLayout.jsx";
import StatusDropdown from "@/Components/Core/StatusDropdown.jsx";
import DueDate from "@/Components/DueDate.jsx";
import PickupReady from "@/Components/PickupReady.jsx";
import TrackingNumber from "@/Components/TrackingNumber.jsx";
import React from "react";
import { isPickup, orderAddress } from "@/orderAddress.js";
import { formatDay } from "@/visitorFormat.js";

const Order = ({order, shippingPrice, visitor, attempts = []}) => {
    // Back to the board or the table with the same dates
    const cameFrom = globalThis.document?.referrer ?? ''; // There is no document on the server
    const backTo = /\/admin\/(orders|table-orders)(\?|$)/.test(cameFrom) ? cameFrom : route('admin.tableOrders');
    const contact = order.shipping ?? order.user;

    return <AdminLayout>

        <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
            <div className="px-4 py-6 sm:px-6">
                <h3 className="text-base font-semibold leading-7 text-gray-900">Order Information</h3>
                <p className="mt-1 max-w-2xl text-sm leading-6 text-gray-500">Order Number: {order.order_number}</p>
            </div>
            <div className="border-t border-gray-100">
                <dl className="divide-y divide-gray-100">
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Customer Name</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{order.user.first_name} {order.user.last_name}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Customer Email</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{order.user.email}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Shipping Address</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{orderAddress(order)}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Phone</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{contact.phone_number}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Apartment</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{(!isPickup(order) && contact.apartment) || '-'}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Postal Code</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{contact.postal_code || '-'}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Note</dt>
                        <dd className="mt-1 whitespace-pre-line break-words text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{order.note || '-'}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Price</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{order.price} rsd</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Shipping</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{shippingPrice} rsd</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Total</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{Number(order.price) + shippingPrice} rsd</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Created At</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{order.created_at.split('T')[0]}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Came By</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">{visitor ? <>
                            {visitor.place || 'Direct or unknown'}{visitor.tag && `, tag ${visitor.tag}`}. Visits before the order: {visitor.visits}, the first on {formatDay(visitor.since)} <a className="block text-indigo-700" href={`/admin/visitors/${visitor.id}`}>History of visitor {visitor.label}</a>
                        </> : 'Not known'}</dd>
                    </div>
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Status</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">
                            <StatusDropdown order={order}/>
                        </dd>
                    </div>
                    {order.cancellation_reason && <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900">Cancellation Reason</dt>
                        <dd className="mt-1 whitespace-pre-line break-words text-sm leading-6 text-red-700 sm:col-span-2 sm:mt-0">{order.cancellation_reason}</dd>
                    </div>}
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900"><label htmlFor="due_date">Due Date</label></dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0"><DueDate order={order}/></dd>
                    </div>
                    {!isPickup(order) && <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900"><label htmlFor="tracking_number">Tracking Number</label></dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0"><TrackingNumber order={order}/></dd>
                    </div>}
                    {isPickup(order) && <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium text-gray-900"><label htmlFor="pickup_ready_at">Pickup at</label></dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0"><PickupReady order={order}/></dd>
                    </div>}
                    <div className="px-4 py-6 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
                        <dt className="text-sm font-medium leading-6 text-gray-900">Order Lines</dt>
                        <dd className="mt-1 text-sm leading-6 text-gray-700 sm:col-span-2 sm:mt-0">
                            {order.order_lines.map((orderLine, index) => (
                                <div key={orderLine.id} className={'flex items-center pt-2 pb-2 mt-4'}>
                                    <div className="shrink-0">
                                        <img className="h-7 w-7 rounded-full" src={orderLine.product.product_image.path} alt="" />
                                    </div>
                                    <span className="ml-2">{orderLine.quantity} × {orderLine.product.name} ({orderLine.price} rsd)</span>
                                    <div className="ml-2">
                                        {orderLine.modifiers.map(modifier => (
                                            <div key={modifier.id} className="ml-2">{modifier.modifier_group.name}: {modifier.value}: {modifier.description}; {modifier.price} rsd</div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </dd>
                    </div>
                </dl>
            </div>
            <div class="flex justify-end">
                <a href={backTo} class="bg-indigo-600 hover:bg-blue-700 text-white font-bold py-2 px-4 m-2 rounded-sm">
                    Back
                </a>
            </div>
        </div>

        {attempts.length > 0 && <div className="mt-6 rounded-lg bg-white p-4 shadow-sm">
            <h2 className="font-semibold">Creation attempts and payloads</h2>
            {attempts.map(attempt => <a key={attempt.id} href={`/admin/order-attempts/${attempt.id}`} className="mt-2 block break-all text-sm text-indigo-700">
                {attempt.id} · {attempt.status.replaceAll('_', ' ')}
            </a>)}
        </div>}
        <OrderHistory endpoint={`/admin/orders/${order.id}/history`}/>
    </AdminLayout>
}

export default Order;
