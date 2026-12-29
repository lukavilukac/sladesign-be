export const CANCELLATION_REQUESTED = 6;
export const CANCELED = 7;

// In the same order as the columns of the board, which come with their names from the table order_statuses.
export const orderStatuses = [
    {id: 1, name: 'Pending', color: 'bg-gray-50 text-gray-600 ring-gray-500/10'},
    {id: 2, name: 'In Progress', color: 'bg-blue-50 text-blue-700 ring-blue-700/10'},
    {id: 3, name: 'Sent', color: 'bg-yellow-400/10 text-yellow-500 ring-yellow-400/20'},
    {id: 4, name: 'Paid', color: 'bg-green-500/10 text-green-400 ring-green-500/20'},
    {id: CANCELLATION_REQUESTED, name: 'Cancellation requested', color: 'bg-orange-50 text-orange-700 ring-orange-600/20'},
    {id: CANCELED, name: 'Canceled', color: 'bg-red-50 text-red-700 ring-red-600/10'},
    {id: 5, name: 'Failed', color: 'bg-pink-400/10 text-pink-400 ring-pink-400/20'},
];

export const findStatus = (id) => orderStatuses.find((status) => status.id === Number(id));

// Late is only an order that is still in the shop.
export const isLate = ({due_date: dueDate, order_status_id: status}) => Boolean(dueDate) && [1, 2].includes(Number(status))
    && dueDate < new Date().toLocaleDateString('en-CA', {timeZone: 'Europe/Belgrade'});
