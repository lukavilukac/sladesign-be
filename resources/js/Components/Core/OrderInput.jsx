const OrderInput = ({ order, row, label }) => <>
    <input
        type="number"
        min={1}
        max={9999}
        step={1}
        aria-label={label}
        value={order.value(row)}
        onChange={(e) => order.change(row, e.target.value)}
        onWheel={(e) => e.currentTarget.blur()} // Scrolling the list must not change the number
        className="block w-20 rounded-md border-0 py-1.5 text-gray-900 shadow-xs ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:text-sm sm:leading-6"
    />
    {order.error(row) && <div className="mt-1 whitespace-normal text-red-500">{order.error(row)}</div>}
</>;

export default OrderInput;
