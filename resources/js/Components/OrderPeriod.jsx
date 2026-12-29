// Opens the same page with the chosen days in its address. The key shows the days the server has settled on.
export default function OrderPeriod({from, to, today, children}) {
    return <form key={`${from} ${to}`} method="get" aria-label="Period" className="flex flex-wrap items-center gap-2 text-sm">
        <label className="flex items-center gap-2 text-gray-700">From
            <input type="date" name="from" defaultValue={from} max={today} className="rounded border-gray-300 text-sm"/>
        </label>
        <label className="flex items-center gap-2 text-gray-700">to
            <input type="date" name="to" defaultValue={to} max={today} className="rounded border-gray-300 text-sm"/>
        </label>
        {children}
        <button className="rounded bg-indigo-600 px-3 py-2 font-semibold text-white hover:bg-indigo-500">Show</button>
    </form>;
}
