import { Fragment, useState } from 'react'
import { Menu, Transition } from '@headlessui/react'
import { ChevronDownIcon } from '@heroicons/react/20/solid'
import {router} from "@inertiajs/react";
import CancellationReason from "@/Components/CancellationReason.jsx";
import StatusBadge from "@/Components/Core/StatusBadge.jsx";
import { CANCELLATION_REQUESTED, orderStatuses } from "@/orderStatuses.js";

function classNames(...classes) {
    return classes.filter(Boolean).join(' ')
}

const StatusDropdown = ({order}) => {

    const [askingReason, setAskingReason] = useState(false);

    const handleClick = (statusId) => {
        if (statusId === CANCELLATION_REQUESTED) {
            setAskingReason(true);
            return;
        }
        router.patch(route("admin.orders.update-order-status", order.id), {order_status_id: statusId}, {preserveScroll: true});
    }

    return <>
        {askingReason && <CancellationReason order={order} onClose={() => setAskingReason(false)}/>}
        <Menu as="div" className="relative inline-block text-left">
            <div>
                <Menu.Button className="inline-flex w-full justify-center gap-x-1.5 rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-xs ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                    <StatusBadge status={order.order_status_id} />
                    <ChevronDownIcon className="-mr-1 h-5 w-5 text-gray-400" aria-hidden="true" />
                </Menu.Button>
            </div>

            <Transition
                as={Fragment}
                enter="transition ease-out duration-100"
                enterFrom="transform opacity-0 scale-95"
                enterTo="transform opacity-100 scale-100"
                leave="transition ease-in duration-75"
                leaveFrom="transform opacity-100 scale-100"
                leaveTo="transform opacity-0 scale-95"
            >
                <Menu.Items anchor="bottom end" className="z-10 w-56 origin-top-right rounded-md [--anchor-gap:8px] bg-white shadow-lg ring-1 ring-black/5 focus:outline-hidden">
                    <div className="py-1">
                        {orderStatuses.map((status) =>
                            <Menu.Item key={status.id}>
                                {({ active }) => (
                                    <span
                                        onClick={() => handleClick(status.id)}
                                        className={classNames(
                                            active ? 'bg-gray-100 text-gray-900' : 'text-gray-700',
                                            'block px-4 py-2 text-sm'
                                        )}
                                    >
                                        {status.name}
                                    </span>
                                )}
                            </Menu.Item>
                        )}
                    </div>
                </Menu.Items>
            </Transition>
        </Menu>
    </>
}

export default StatusDropdown;
