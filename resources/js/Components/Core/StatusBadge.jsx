import { findStatus } from '@/orderStatuses.js';

const StatusBadge = ({status}) => {
    const {name, color} = findStatus(status) ?? {};

    return name && <span className={`inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ${color}`}>
        {name}
    </span>;
}

export default StatusBadge;
