import { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout.jsx';

const number = value => Number(value).toLocaleString('sr-RS');
const formatDay = day => day.split('-').reverse().join('. ') + '.';
// Short and readable in an address: "Novogodišnje mašne!" becomes "novogodisnje-masne".
const linkName = text => text.toLowerCase().replaceAll('đ', 'dj').normalize('NFD').replace(/\p{M}/gu, '')
    .replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '');
const daysBefore = (day, count) => new Date(Date.parse(day) - count * 86400000).toISOString().slice(0, 10);

const detailNames = {
    add_to_cart: { title: 'Where products are added', card: 'Button on a product card', product: 'Product page' },
    view_cart: { title: 'Where the cart is opened', header: 'Cart icon in the header', product: 'Product page, after adding', checkout: 'Checkout page' },
    checkout_error: {
        title: 'Errors at checkout', network: 'No answer from the server', server: 'Error on the server',
        too_many: 'Too many orders', unavailable: 'Product no longer for sale', invalid: 'Details not accepted'
    }
};

const Section = ({ title, note, children }) => (
    <section className="rounded-lg bg-white p-6 shadow-sm">
        <h2 className="text-base font-semibold text-gray-900">{title}</h2>
        {note && <p className="mt-1 max-w-3xl text-sm text-gray-600">{note}</p>}
        <div className="mt-4">{children}</div>
    </section>
);

const Tile = ({ label, value, note }) => (
    <div className="rounded-lg bg-white p-5 shadow-sm">
        <dt className="text-sm text-gray-600">{label}</dt>
        <dd className="mt-1 text-2xl font-semibold text-gray-900">{value}</dd>
        {note && <dd className="mt-1 text-sm text-gray-500">{note}</dd>}
    </div>
);

const Table = ({ label, columns, rows, empty = 'Nothing in this period yet.' }) => rows.length === 0
    ? <p className="text-sm text-gray-500">{empty}</p>
    : <div className="overflow-x-auto">
        <table aria-label={label} className="w-full text-left text-sm">
            <thead><tr>{columns.map(({ name, text }) => (
                <th key={name} scope="col" className={`py-2 pr-4 font-semibold text-gray-900 ${text ? '' : 'text-right'}`}>{name}</th>
            ))}</tr></thead>
            <tbody>{rows.map((row, index) => (
                <tr key={index} className="border-t border-gray-200">{columns.map(({ name, text, value }) => (
                    <td key={name} className={`py-2 pr-4 ${text ? 'break-words text-gray-900' : 'text-right tabular-nums text-gray-700'}`}>{text ? value(row) : number(value(row))}</td>
                ))}</tr>
            ))}</tbody>
        </table>
    </div>;

const VisitsChart = ({ days }) => {
    const [active, setActive] = useState(null);
    const highest = Math.max(...days.map(({ visits }) => visits));
    const shown = active ?? days.reduce((best, day) => day.visits > best.visits ? day : best, days[0]);

    if (highest === 0) return <p className="text-sm text-gray-500">No visits in this period yet.</p>;

    return (
        <div>
            <p aria-live="polite" className="text-sm text-gray-600">
                {active ? '' : 'Most visits: '}{formatDay(shown.day)} <strong className="font-semibold text-gray-900">{number(shown.visits)}</strong>
            </p>
            <div className="mt-3 flex h-40 items-stretch border-b border-gray-300" onMouseLeave={() => setActive(null)}>
                {days.map(day => (
                    // The whole column reacts to the pointer, not only the bar.
                    <div key={day.day} title={`${formatDay(day.day)} ${number(day.visits)}`} onMouseEnter={() => setActive(day)} onClick={() => setActive(day)}
                        className={`flex min-w-0 flex-1 items-end justify-center ${days.length > 100 ? '' : 'px-px'} ${active === day ? 'bg-gray-100' : ''}`}>
                        <div className="w-full max-w-6 rounded-t bg-indigo-600" style={{ height: `${day.visits / highest * 100}%` }}/>
                    </div>
                ))}
            </div>
            <div className="mt-1 flex justify-between text-xs text-gray-500"><span>{formatDay(days[0].day)}</span><span>{formatDay(days.at(-1).day)}</span></div>
        </div>
    );
};

const CopyRow = ({ label, text }) => {
    const [copied, setCopied] = useState(false);
    const copy = async () => {
        await navigator.clipboard.writeText(text);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-gray-200 py-3 text-sm">
            <span className="w-40 flex-none font-medium text-gray-900">{label}</span>
            <code className="min-w-0 flex-1 basis-60 break-all text-gray-700">{text}</code>
            <button type="button" aria-label={`Copy: ${label}`} onClick={copy} className="rounded bg-indigo-600 px-3 py-1.5 font-semibold text-white hover:bg-indigo-500">{copied ? 'Copied' : 'Copy'}</button>
        </div>
    );
};

const InstagramLinks = ({ shopUrl }) => {
    const [name, setName] = useState('');
    const campaign = linkName(name) && `&utm_campaign=${encodeURIComponent(linkName(name))}`;
    const link = place => `${shopUrl}/?utm_source=instagram&utm_medium=${place}`;

    return <>
        <label htmlFor="link-name" className="block text-sm font-medium text-gray-900">Name of the Story or post</label>
        <input id="link-name" type="text" value={name} onChange={event => setName(event.target.value)} maxLength={60} autoComplete="off"
            placeholder="novogodisnje-masne" aria-describedby="link-name-note" className="mt-1 w-full max-w-sm rounded border-gray-300 text-sm"/>
        <p id="link-name-note" className="mb-4 mt-1 max-w-3xl text-sm text-gray-600">Give every Story its own name, then copy the link. Under “Results by link” you will see that name.</p>
        {[['Story', 'story'], ['DM', 'dm'], ['Post', 'post']].map(([label, place]) => <CopyRow key={place} label={label} text={link(place) + campaign}/>)}
        <CopyRow label="Profile link" text={link('bio')}/>
        <CopyRow label="Ads" text="utm_source={{site_source_name}}&utm_medium=paid&utm_campaign={{campaign.id}}&utm_content={{ad.id}}"/>
        <p className="text-sm text-gray-600">For ads, paste the text into the field “URL parameters” in Meta Ads Manager. Meta fills in the campaign and the ad by itself.</p>
    </>;
};

export default function Analytics({ from, to, today, countedSince, totals, orders, days, sources, sites, links, products, details, shopUrl }) {
    const periods = [['Today', 0], ['7 days', 6], ['30 days', 29], ['90 days', 89]].map(([name, before]) => ({ name, from: daysBefore(today, before) }));

    return <AdminLayout>
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-xl font-semibold text-gray-900">Analytics</h1>
                    <p className="mt-1 text-sm text-gray-600">
                        {countedSince ? `Visits are counted since ${formatDay(countedSince)}` : 'Nothing has been counted yet.'} Nothing is stored about a single visitor.
                    </p>
                </div>
                <div className="flex flex-wrap items-end gap-3 text-sm">
                    <nav aria-label="Period" className="flex gap-1">
                        {periods.map(period => {
                            const current = to === today && from === period.from;
                            return <a key={period.name} href={`/admin/analytics?from=${period.from}&to=${today}`} aria-current={current ? 'page' : undefined}
                                className={`rounded px-3 py-2 font-medium ${current ? 'bg-indigo-600 text-white' : 'text-gray-700 hover:bg-gray-100'}`}>{period.name}</a>;
                        })}
                    </nav>
                    <form method="get" className="flex flex-wrap items-center gap-2">
                        <input type="date" name="from" aria-label="From" defaultValue={from} max={today} className="rounded border-gray-300 text-sm"/>
                        <input type="date" name="to" aria-label="To" defaultValue={to} max={today} className="rounded border-gray-300 text-sm"/>
                        <button className="rounded bg-indigo-600 px-3 py-2 font-semibold text-white hover:bg-indigo-500">Show</button>
                    </form>
                </div>
            </div>

            <dl className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Tile label="Visits" value={number(totals.visit ?? 0)}/>
                <Tile label="Product views" value={number(totals.view_product ?? 0)}/>
                <Tile label="Added to cart" value={number(totals.add_to_cart ?? 0)}/>
                <Tile label="Checkout opened" value={number(totals.begin_checkout ?? 0)}/>
                <Tile label="Orders" value={number(orders.count)} note={orders.failed > 0 ? `${number(orders.failed)} failed` : undefined}/>
                <Tile label="Value of orders" value={`${number(orders.value)} RSD`} note="Without delivery and failed orders"/>
                <Tile label="Cart opened" value={number(totals.view_cart ?? 0)}/>
                <Tile label="Errors at checkout" value={number(totals.checkout_error ?? 0)}/>
            </dl>
            <p className="-mt-3 text-sm text-gray-600">These are numbers of actions, not of people: one person can come several times and open the same product twice. Orders are all orders in the period, whether or not the visit was counted.</p>

            <Section title="Visits by day"><VisitsChart days={days}/></Section>

            <Section title="Where visits come from">
                <Table label="Where visits come from" rows={sources} columns={[
                    { name: 'Source', text: true, value: row => row.name },
                    { name: 'Visits', value: row => row.visits },
                    { name: 'On a phone', value: row => row.phone }
                ]}/>
                {sites.length > 0 && <div className="mt-5"><Table label="Other sites" rows={sites} columns={[
                    { name: 'Other, by site', text: true, value: row => row.name },
                    { name: 'Visits', value: row => row.visits }
                ]}/></div>}
            </Section>

            <Section title="Results by link" note="An order belongs to a link only when it is made in the same visit, so a link can have brought more than you see here. Orders that fail later are not taken away.">
                <Table label="Results by link" rows={links} empty="No visits from Instagram, Facebook or an ad in this period yet." columns={[
                    { name: 'Link', text: true, value: row => <>
                        <span className="font-medium">{row.campaign || row.source}</span>
                        <span className="block text-gray-600">{[row.campaign && row.source, row.ad && `ad ${row.ad}`].filter(Boolean).join(', ')}</span>
                    </> },
                    { name: 'Visits', value: row => row.visits },
                    { name: 'Orders', value: row => row.orders }, // Before the steps, to be seen on a phone without scrolling
                    { name: 'Value, RSD', value: row => row.value },
                    { name: 'Added to cart', value: row => row.added },
                    { name: 'Checkout opened', value: row => row.checkouts }
                ]}/>
            </Section>

            <Section title="Products">
                <Table label="Products" rows={products} columns={[
                    { name: 'Product', text: true, value: row => row.name },
                    { name: 'Views', value: row => row.views },
                    { name: 'Added to cart', value: row => row.added },
                    { name: 'Ordered pieces', value: row => row.ordered }
                ]}/>
            </Section>

            <div className="grid gap-6 xl:grid-cols-3">
                {Object.entries(detailNames).map(([event, { title, ...names }]) => (
                    <Section key={event} title={title}>
                        <Table label={title} rows={details[event] ?? []} columns={[
                            { name: 'Place', text: true, value: row => names[row.detail] ?? row.detail },
                            { name: 'Times', value: row => row.total }
                        ].map((column, index) => index === 0 && event === 'checkout_error' ? { ...column, name: 'Error' } : column)}/>
                    </Section>
                ))}
            </div>

            <Section title="Links for Instagram" note="Put each link in its own place, so that the visits can be told apart. For another page, open it in the shop and add the part from the question mark to its address.">
                <InstagramLinks shopUrl={shopUrl}/>
            </Section>

            <Section title="Do not count my visits" note="Open the first link once in every browser you use, also in the one inside the Instagram app. The second link turns counting on again.">
                <CopyRow label="Do not count" text={`${shopUrl}/?brojanje=ne`}/>
                <CopyRow label="Count again" text={`${shopUrl}/?brojanje=da`}/>
            </Section>
        </div>
    </AdminLayout>;
}
