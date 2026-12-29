import AdminLayout from "@/Layouts/AdminLayout.jsx";
import axios from "axios";
import React, {useEffect, useState} from 'react';
import StatusBadge from "@/Components/Core/StatusBadge.jsx";
import StatusDropdown from "@/Components/Core/StatusDropdown.jsx";
import OrderPeriod from "@/Components/OrderPeriod.jsx";
import {usePage} from "@inertiajs/react";
import { orderAddress } from "@/orderAddress.js";
import { compareStatus, isLate, orderStatuses } from "@/orderStatuses.js";

const TableOrders = ({from, to, today, statuses}) => {

    const [orders, setOrders] = useState(null);

    const { props } = usePage();
    const { flash } = props;

    useEffect(() => {
        // Function to fetch data from the API
        const fetchOrders = async () => {
            try {
                const response = await axios.get(route('admin.orders.all'), {params: {from, to}});
                // const json = await response.json();
                const {orders, orderIds} = response.data.json;
                setOrders(orderIds.map((id) => orders[id]).filter((order) => statuses.includes(Number(order.order_status_id)))
                    .sort(compareStatus)); // Within a status they stay sorted by the due date
            } catch (error) {
                console.error('Error fetching data:', error);
            }
        };

        // Call the fetchData function on page load
        fetchOrders();
    }, [flash, from, to, statuses]);

    return <AdminLayout>

        <div className="px-4 sm:px-6 lg:px-8">
            <div className="sm:flex sm:items-center">
                <div className="sm:flex-auto">
                    <h1 className="text-base font-semibold leading-6 text-gray-900">Orders</h1>
                    <p className="mt-2 text-sm text-gray-700">
                        A list of the orders with the chosen dates and statuses including their info.
                    </p>
                </div>
{/*                <div className="mt-4 sm:ml-16 sm:mt-0 sm:flex-none">
                    <a
                        href={route('admin.modifiers.new')}
                        type="button"
                        className="block rounded-md bg-indigo-600 px-3 py-2 text-center text-sm font-semibold text-white shadow-xs hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                    >
                        Add Modifier
                    </a>
                </div>*/}
            </div>
            <div className="mt-4"><OrderPeriod from={from} to={to} today={today}>
                <fieldset className="flex flex-wrap items-center gap-x-4 gap-y-2 sm:mx-2">
                    <legend className="sr-only">Status</legend>
                    <input type="hidden" name="status" value=""/> {/* Replaced by the checked ones. Without them it asks for all, not for the default. */}
                    {orderStatuses.map(({id}) => <label key={id} className="flex cursor-pointer items-center gap-1.5">
                        <input type="checkbox" name="status[]" value={id} defaultChecked={statuses.includes(id)} className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"/>
                        <StatusBadge status={id}/>
                    </label>)}
                </fieldset>
            </OrderPeriod></div>
            <div className="mt-8 flow-root">
                <div className="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
                    <div className="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
                        <table className="min-w-full divide-y divide-gray-300">
                            <thead>
                            <tr>
                                <th scope="col" className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">
                                    Order
                                </th>
                                <th scope="col" className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">
                                    Address
                                </th>
                                <th scope="col" className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">
                                    Customer
                                </th>
                                <th scope="col" className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">
                                    Date
                                </th>
                                <th scope="col" className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">
                                    Due date
                                </th>
                                <th scope="col" className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">
                                    Price
                                </th>
                                <th scope="col" className="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">
                                    Status
                                </th>
                                <th scope="col" className="relative py-3.5 pl-3 pr-4 sm:pr-0">
                                    <span className="sr-only">Edit</span>
                                </th>
                            </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 bg-white">
                            {orders && orders.map((order) => (
                                <tr key={order.id}>
                                    <td className="whitespace-nowrap py-5 pl-4 pr-3 text-sm font-medium text-gray-900 sm:pl-0">{order.order_number}</td>
                                    <td className="whitespace-nowrap py-5 pl-4 pr-3 text-sm sm:pl-0">
                                        <div className="flex items-center">
                                            <div className="h-11 w-11 shrink-0">
                                                {/*<img className="h-11 w-11 rounded-full" src={modifier.image} alt="" />*/}
                                            </div>
                                            <div className="ml-4">
                                                <div className="font-medium text-gray-900">{orderAddress(order)}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div className="flex items-center">
                                            <div className="ml-4">
                                                <div className="font-medium text-gray-900">{order.user.first_name + ' ' + order.user.last_name}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div className="flex items-center">
                                            <div className="ml-4">
                                                <div className="font-medium text-gray-900">{order.order_date}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="whitespace-nowrap">
                                        <div className={`ml-4 font-medium ${isLate(order) ? 'text-red-700' : 'text-gray-900'}`}>{order.due_date ?? '-'}</div>
                                    </td>
                                    <td>
                                        <div className="flex items-center">
                                            <div className="ml-4">
                                                <div className="font-medium text-gray-900">{order.price}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div className="flex items-center">
                                            <div className="ml-4">
                                                <StatusDropdown order={order}/>
                                            </div>
                                        </div>
                                    </td>
                                    <td className="relative whitespace-nowrap py-5 pl-3 pr-4 text-right text-sm font-medium sm:pr-0">
                                        <a href={route('admin.orders.show', order.id)} className="text-indigo-600 hover:text-indigo-900">
                                            View<span className="sr-only">, {order.order_number}</span>
                                        </a>
                                    </td>
                                </tr>
                            ))}
                            </tbody>
                        </table>
                        {orders && orders.length === 0 && <p className="py-6 text-sm text-gray-500">No orders with these dates and statuses.</p>}
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
}

export default TableOrders;
