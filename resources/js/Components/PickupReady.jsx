import { useForm } from '@inertiajs/react';
import InputError from '@/Components/InputError.jsx';
import PrimaryButton from '@/Components/PrimaryButton.jsx';
import TextInput from '@/Components/TextInput.jsx';

// Every half hour from 08:00 to 21:00
const times = Array.from({length: 27}, (_, index) => `${String(8 + Math.floor(index / 2)).padStart(2, '0')}:${index % 2 ? '30' : '00'}`);
const defaultLength = 6; // Three hours

function TimeSelect({label, value, options, onChange}) {
    // A time saved earlier can be outside the list.
    const shown = value && !options.includes(value) ? [value, ...options].sort() : options;

    return <label className="flex items-center gap-2">
        {label}
        <select required aria-label={`Pickup ${label}`} value={value} onChange={(event) => onChange(event.target.value)}
            className="rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-500 focus:ring-indigo-500">
            <option value="">--:--</option>
            {shown.map((time) => <option key={time} value={time}>{time}</option>)}
        </select>
    </label>;
}

// Saving a time also emails it to the customer, so the button always says what will happen.
export default function PickupReady({order}) {
    const saved = {
        date: order.pickup_ready_at?.slice(0, 10) ?? '',
        from: order.pickup_ready_at?.slice(11, 16) ?? '',
        until: order.pickup_ready_until?.slice(0, 5) ?? '',
    };
    const {data, setData, transform, patch, processing, errors} = useForm(saved);
    const today = new Date().toLocaleDateString('en-CA', {timeZone: 'Europe/Belgrade'});
    const unchanged = Object.keys(saved).every((key) => data[key] === saved[key]);

    const setFrom = (from) => {
        const start = times.indexOf(from);
        const until = start < 0 ? '' : times[Math.min(start + defaultLength, times.length - 1)];
        setData({...data, from, until});
    };

    const submit = (event) => {
        event.preventDefault();
        transform(({date, from, until}) => ({
            pickup_ready_at: date ? `${date}T${from}` : '',
            pickup_ready_until: date ? until : '',
        }));
        // After saving, the page starts over with the new history; after an error the input stays.
        patch(route('admin.orders.update-pickup-ready', order.id), {preserveScroll: true, preserveState: 'errors'});
    };

    let action = 'Save and email customer';
    if (saved.date && unchanged) action = 'Email again';
    if (saved.date && !data.date) action = 'Remove time';
    const ready = data.date ? data.from && data.until : saved.date;

    return <form onSubmit={submit} noValidate>
        <div className="flex flex-wrap items-center gap-3">
            <TextInput
                id="pickup_ready_at"
                type="date"
                min={today}
                value={data.date}
                onClick={(event) => event.target.showPicker?.()} // The calendar opens from the whole field
                onChange={(event) => setData('date', event.target.value)}
                aria-describedby="pickup_ready_at_help"
                className="text-sm"
            />
            <TimeSelect label="from" value={data.from} options={times.slice(0, -1)} onChange={setFrom}/>
            <TimeSelect label="to" value={data.until} options={times.filter((time) => time > data.from)} onChange={(until) => setData('until', until)}/>
            <PrimaryButton disabled={processing || !ready}>{processing ? 'Sending…' : action}</PrimaryButton>
        </div>
        <p id="pickup_ready_at_help" className="mt-2 text-gray-500">The customer gets an email with the day and the time when the order can be picked up.</p>
        <InputError role="alert" className="mt-2" message={errors.pickup_ready_at ?? errors.pickup_ready_until}/>
    </form>;
}
