import { useForm, usePage } from '@inertiajs/react';
import InputError from '@/Components/InputError.jsx';
import PrimaryButton from '@/Components/PrimaryButton.jsx';
import TextInput from '@/Components/TextInput.jsx';

// Saving a time also emails it to the customer, so the button always says what will happen.
export default function PickupReady({order}) {
    const {flash} = usePage().props;
    const saved = order.pickup_ready_at?.slice(0, 16).replace(' ', 'T') ?? '';
    const {data, setData, patch, processing, errors} = useForm({pickup_ready_at: saved});
    const entered = data.pickup_ready_at;

    const submit = (event) => {
        event.preventDefault();
        // After saving, the page starts over with the new history; after an error the input stays.
        patch(route('admin.orders.update-pickup-ready', order.id), {preserveScroll: true, preserveState: 'errors'});
    };

    let action = 'Save and email customer';
    if (saved && entered === saved) action = 'Email again';
    if (saved && !entered) action = 'Remove time';

    return <form onSubmit={submit}>
        <div className="flex flex-wrap items-center gap-3">
            <TextInput
                id="pickup_ready_at"
                type="datetime-local"
                value={entered}
                onChange={(event) => setData('pickup_ready_at', event.target.value)}
                aria-describedby="pickup_ready_at_help"
                className="text-sm"
            />
            <PrimaryButton disabled={processing || (!saved && !entered)}>{processing ? 'Sending…' : action}</PrimaryButton>
        </div>
        <p id="pickup_ready_at_help" className="mt-2 text-gray-500">The customer gets an email with the date and time from which the order can be picked up.</p>
        <InputError role="alert" className="mt-2" message={errors.pickup_ready_at ?? flash.error}/>
    </form>;
}
