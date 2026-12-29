import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import InputError from '@/Components/InputError.jsx';
import AdminLayout from '@/Layouts/AdminLayout.jsx';

const number = value => Number(value).toLocaleString('sr-RS');
const formatDay = day => day.split('-').reverse().join('. ') + '.';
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
                <tr key={index} className={row.nested ? '' : 'border-t border-gray-200'}>{columns.map(({ name, text, value }) => (
                    <td key={name} className={`${row.nested ? 'pb-2' : 'py-2'} pr-4 ${text ? 'break-words text-gray-900' : 'text-right tabular-nums text-gray-700'}`}>{text ? value(row) : number(value(row))}</td>
                ))}</tr>
            ))}</tbody>
        </table>
    </div>;

// A row for every tag, and under it its places or its products.
const underTags = (tags, name) => tags.flatMap(tag => [tag, ...tag[name].map(row => ({ ...row, nested: true }))]);

const TagName = ({ row }) => row.nested
    ? <span className="block pl-4 text-gray-600">{row.name}{row.ad && `, ad ${row.ad}`}</span>
    : <>
        {row.name
            ? <a href={`/admin/visitors?tag=${encodeURIComponent(row.name)}&show=ordered`} className="font-semibold text-indigo-700">{row.name}</a>
            : <span className="font-semibold">Without a tag</span>}
        {row.name && !row.saved && <span className="block text-gray-600">Not in your list of tags</span>}
    </>;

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

const CopyRow = ({ label, text, tag }) => {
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
            <button type="button" aria-label={`Copy: ${label}${tag ? `, ${tag}` : ''}`} onClick={copy} className="rounded bg-indigo-600 px-3 py-1.5 font-semibold text-white hover:bg-indigo-500">{copied ? 'Copied' : 'Copy'}</button>
        </div>
    );
};

const NewTag = () => {
    const { data, setData, post, processing, errors, reset } = useForm({ name: '' });
    const submit = event => {
        event.preventDefault();
        post(route('admin.analytics.tags.create'), { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} className="mb-4">
            <label htmlFor="tag" className="block text-sm font-medium text-gray-900">New tag</label>
            <div className="mt-1 flex flex-wrap gap-2">
                <input id="tag" type="text" value={data.name} onChange={event => setData('name', event.target.value)} maxLength={60} autoComplete="off"
                    placeholder="novogodisnje-masne" className="w-full max-w-sm rounded border-gray-300 text-sm"/>
                <button disabled={processing} className="rounded bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-50">Add tag</button>
            </div>
            <InputError role="alert" className="mt-2" message={errors.name}/>
        </form>
    );
};

// The addresses are those of the Serbian pages of the shop.
const PageChoice = ({ pages, value, onChange }) => (
    <div className="mb-4">
        <label htmlFor="link-page" className="block text-sm font-medium text-gray-900">Links open</label>
        <select id="link-page" value={value} onChange={event => onChange(event.target.value)} className="mt-1 w-full max-w-sm rounded border-gray-300 text-sm">
            <option value="/">Home page</option>
            {[['Categories', '/kategorije/', pages.categories], ['Products', '/proizvod/', pages.products]].map(([label, path, items]) => items.length > 0 && (
                <optgroup key={path} label={label}>
                    {items.map(({ id, name, slug }) => <option key={id} value={path + slug}>{name}</option>)}
                </optgroup>
            ))}
        </select>
    </div>
);

const TagLinks = ({ tag: { id, name }, pageUrl, open }) => {
    const remove = () => {
        if (window.confirm(`Delete the tag "${name}"? Its links still open the shop and its results stay here, but its visitors are no longer asked for consent.`)) {
            router.delete(route('admin.analytics.tags.delete', id), { preserveScroll: true });
        }
    };

    return (
        <details open={open} className="border-t border-gray-200 py-3 text-sm">
            <summary className="cursor-pointer font-semibold text-gray-900">{name}</summary>
            <div className="mt-3 sm:pl-4">
                {[['Story', 'story'], ['Post', 'post'], ['Reel', 'reel'], ['DM', 'dm']].map(([label, place]) => (
                    <CopyRow key={place} label={label} tag={name} text={`${pageUrl}?utm_source=instagram&utm_medium=${place}&utm_campaign=${name}`}/>
                ))}
                <CopyRow label="Ads, website URL" tag={name} text={pageUrl}/>
                <CopyRow label="Ads, URL parameters" tag={name} text={`utm_source={{site_source_name}}&utm_medium=paid&utm_campaign=${name}&utm_content={{ad.id}}`}/>
                <button type="button" aria-label={`Delete tag: ${name}`} onClick={remove} className="mt-1 font-medium text-red-600 hover:text-red-900">Delete tag</button>
            </div>
        </details>
    );
};

export default function Analytics({ from, to, today, countedSince, totals, orders, days, sources, sites, tags, savedTags, pages, products, details, shopUrl }) {
    const [linkPage, setLinkPage] = useState('/');
    const pageUrl = shopUrl + linkPage;
    const answers = Object.fromEntries((details.link_consent ?? []).map(({ detail, total }) => [detail, total]));
    const periods = [['Today', 0], ['7 days', 6], ['30 days', 29], ['90 days', 89]].map(([name, before]) => ({ name, from: daysBefore(today, before) }));

    return <AdminLayout>
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-xl font-semibold text-gray-900">Analytics</h1>
                    <p className="mt-1 text-sm text-gray-600">
                        {countedSince ? `Visits are counted since ${formatDay(countedSince)}` : 'Nothing has been counted yet.'} These are only totals; the visitors who accepted to be followed are under Visitors.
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
                <Tile label="Orders" value={number(orders.count)} note={orders.unsuccessful > 0 ? `${number(orders.unsuccessful)} canceled or failed` : undefined}/>
                <Tile label="Value of orders" value={`${number(orders.value)} RSD`} note="Without delivery, canceled and failed orders"/>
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

            <Section title="Results by tag" note="An order belongs to a tag when it is made in the same visit, or in the same browser up to 30 days later if the visitor accepted that the shop follows the visits. Click a tag to see its orders and visitors who accepted. So a tag can have brought more than you see here. Orders that fail later are not taken away.">
                <Table label="Results by tag" rows={underTags(tags, 'places')} empty="No visits from Instagram, Facebook or an ad in this period yet." columns={[
                    { name: 'Tag', text: true, value: row => <TagName row={row}/> },
                    { name: 'Visits', value: row => row.visits },
                    { name: 'Orders', value: row => row.orders }, // Before the steps, to be seen on a phone without scrolling
                    { name: 'Value, RSD', value: row => row.value },
                    { name: 'Added to cart', value: row => row.added },
                    { name: 'Checkout opened', value: row => row.checkouts }
                ]}/>
                {details.link_consent && <p className="mt-4 text-sm text-gray-600">Asked whether the shop may follow their visits: {number(answers.yes ?? 0)} accepted, {number(answers.no ?? 0)} did not.</p>}
            </Section>

            <Section title="Products by tag" note="What the visitors of each tag added to the cart and ordered.">
                <Table label="Products by tag" empty="Nothing was added to the cart from a link with a tag in this period yet." columns={[
                    { name: 'Tag and product', text: true, value: row => <TagName row={row}/> },
                    { name: 'Added to cart', value: row => row.added },
                    { name: 'Ordered pieces', value: row => row.ordered }
                ]} rows={underTags(tags.filter(tag => tag.products.length > 0).map(tag => ({
                    ...tag, ordered: tag.products.reduce((sum, { ordered }) => sum + ordered, 0)
                })), 'products')}/>
            </Section>

            <Section title="Tags and links for Instagram" note="Make one tag for one campaign and use it in the Story, the post and the Reel. Each place has its own link, so you see them both together and separately. Only visitors whose link has a tag from this list are asked whether the shop may follow their visits.">
                <NewTag/>
                <PageChoice pages={pages} value={linkPage} onChange={setLinkPage}/>
                {savedTags.map((tag, index) => <TagLinks key={tag.id} tag={tag} pageUrl={pageUrl} open={index === 0}/>)}
                <CopyRow label="Profile link" text={`${pageUrl}?utm_source=instagram&utm_medium=bio`}/>
                <ul className="max-w-3xl list-disc space-y-1 pl-5 text-sm text-gray-600">
                    <li>Choose under “Links open” whether the links lead to the home page, a category or a product. The results of a tag are counted together for all pages.</li>
                    <li>On an ordinary account a link in the caption of a post or a Reel cannot be tapped. Put it in your profile, where there is room for 5 links, or send it in a DM.</li>
                    <li>For ads, paste the two texts into the fields “Website URL” and “URL parameters” in Meta Ads Manager. Meta fills in the network and the ad by itself.</li>
                </ul>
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

            <Section title="Do not count my visits" note="Open the first link once in every browser you use, also in the one inside the Instagram app. The second link turns counting on again.">
                <CopyRow label="Do not count" text={`${shopUrl}/?brojanje=ne`}/>
                <CopyRow label="Count again" text={`${shopUrl}/?brojanje=da`}/>
            </Section>
        </div>
    </AdminLayout>;
}
