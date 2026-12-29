import { CalendarDaysIcon, CreditCardIcon, UserCircleIcon, CurrencyDollarIcon, ClockIcon, MapPinIcon } from '@heroicons/react/20/solid'
import MainModal from "@/Components/Modals/MainModal.jsx";
import {useState} from "react";
import OrderModalContent from "@/Components/Modals/Contents/OrderModalContent.jsx";
import { isPickup, orderAddress, pickupTime } from "@/orderAddress.js";
import { isLate } from "@/orderStatuses.js";

export default function OrderCard({order, toggleOpenModal}) {

    const [openModal, setOpenModal] = useState(false);

    const toggleModal = () => {
        setOpenModal(true);
    }

    return (
            <>
                <MainModal open={openModal} setOpen={setOpenModal}>
                    <OrderModalContent order={order} address={orderAddress(order)} setOpenModal={setOpenModal}/>
                </MainModal>
                <div className="overflow-hidden rounded-xl border border-gray-200 shadow-sm bg-white">

                    <div className="border-b border-gray-200 px-1 py-1">
                        <div className="-ml-1 -mt-1 flex flex-wrap items-center justify-between">
                            <div className="ml-1 mt-1">
                                <h3 className="text-base text-xs font-semibold leading-6 text-gray-900">{order.user.first_name + ' ' + order.user.last_name}</h3>
                                <p className="text-xs text-gray-500">{order.order_number}</p>
                            </div>
                            <div className="ml-1 mt-1 flex shrink-0 flex-wrap gap-1">
                                <button
                                    onClick={toggleModal}
                                    type="button"
                                    className="relative inline-flex items-center rounded-md bg-indigo-600 px-1 text-xs font-semibold text-white shadow-xs hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                                >
                                    Details
                                </button>
                                <a
                                    href={`/admin/orders/${order.id}`}
                                    draggable={false}
                                    className="inline-flex items-center whitespace-nowrap rounded-md bg-white px-1 text-xs font-semibold text-indigo-700 shadow-xs ring-1 ring-inset ring-indigo-300 hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                                >
                                    View full
                                </a>
                            </div>
                        </div>
                    </div>

                    {order.cancellation_reason && <div className="border-b border-gray-200 bg-red-50 px-1 py-1">
                        <p title={order.cancellation_reason} className="line-clamp-3 text-xs break-words text-red-700">{order.cancellation_reason}</p>
                    </div>}

                    <dl className="-my-2 divide-y divide-gray-100 px-1 py-1 text-sm leading-6">

                        <div className="flex justify-between gap-x-1 pt-4 pb-2">
                            <dt className="text-xs text-gray-500"><CurrencyDollarIcon className={'h5 w-5'}/></dt>
                            <dd className="flex items-start gap-x-2">
                                <div className="text-xs font-bold text-gray-900">{order.price}</div>
                            </dd>
                        </div>

                        <div className="flex justify-between gap-x-1 py-2">
                            <dt className="text-xs text-gray-500"><CalendarDaysIcon className={'h-4 w-4'} /></dt>
                            <dd className="flex items-start gap-x-2">
                                <div className="text-xs font-medium text-gray-900">{order.created_at.split('T')[0]}</div>
                            </dd>
                        </div>

                        {order.due_date && <div className="flex justify-between gap-x-1 py-2">
                            <dt className="text-xs text-gray-500"><ClockIcon className="h-4 w-4"/></dt>
                            <dd className={`text-xs font-bold ${isLate(order) ? 'text-red-700' : 'text-gray-900'}`}>Due {order.due_date}</dd>
                        </div>}

                        <div className="flex justify-between gap-x-1 py-2">
                            <dt className="text-xs text-gray-500"><MapPinIcon className={'h5 w-5'}/></dt>
                            <dd className="flex items-start gap-x-2">
                                <div className="text-xs font-medium text-gray-900">
                                    {orderAddress(order)}
                                    {isPickup(order) && pickupTime(order).map(part => <div key={part} className="whitespace-nowrap text-right font-bold">{part}</div>)}
                                </div>
                            </dd>
                        </div>
                    </dl>

                </div>
            </>
    )
}
