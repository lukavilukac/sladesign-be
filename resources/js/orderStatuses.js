export const CANCELLATION_REQUESTED = 6;
export const CANCELED = 7;

// In the same order as the columns of the board, which come with their names from the table order_statuses.
// Yellow and orange wait for the admin. The border is only the line above a column.
export const orderStatuses = [
    {id: 1, name: 'Pending', color: 'border-amber-400 bg-amber-100 text-amber-800'},
    {id: 2, name: 'In Progress', color: 'border-blue-500 bg-blue-100 text-blue-800'},
    {id: 3, name: 'Sent', color: 'border-violet-500 bg-violet-100 text-violet-800'},
    {id: 4, name: 'Paid', color: 'border-green-500 bg-green-100 text-green-800'},
    {id: CANCELLATION_REQUESTED, name: 'Cancellation requested', color: 'border-orange-500 bg-orange-100 text-orange-800'},
    {id: CANCELED, name: 'Canceled', color: 'border-gray-400 bg-gray-200 text-gray-800'},
    {id: 5, name: 'Failed', color: 'border-red-600 bg-red-100 text-red-800'},
];

// The rows of the table: first the orders with work to do, then the others as on the board.
const tableOrder = [1, 2, CANCELLATION_REQUESTED, 3, 4, CANCELED, 5];
export const compareStatus = (a, b) => tableOrder.indexOf(Number(a.order_status_id)) - tableOrder.indexOf(Number(b.order_status_id));

export const findStatus = (id) => orderStatuses.find((status) => status.id === Number(id));

// Late is only an order that is still in the shop.
export const isLate = ({due_date: dueDate, order_status_id: status}) => Boolean(dueDate) && [1, 2].includes(Number(status))
    && dueDate < new Date().toLocaleDateString('en-CA', {timeZone: 'Europe/Belgrade'});
