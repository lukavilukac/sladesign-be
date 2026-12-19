import { useForm, usePage } from '@inertiajs/react';
import InputError from '@/Components/InputError.jsx';
import PrimaryButton from '@/Components/PrimaryButton.jsx';
import TextInput from '@/Components/TextInput.jsx';

// Saving a number also emails it to the customer, so the button always says what will happen.
export default function TrackingNumber({order}) {
    const {flash} = usePage().props;
    const saved = order.tracking_number ?? '';
    const {data, setData, patch, processing, errors} = useForm({tracking_number: saved});
    const entered = data.tracking_number.trim();

    const submit = (event) => {
        event.preventDefault();
        // After saving, the page starts over with the new status and history; after an error the input stays.
        patch(route('admin.orders.update-tracking-number', order.id), {preserveScroll: true, preserveState: 'errors'});
    };

    let action = 'Save and email customer';
    if (saved && entered === saved) action = 'Email again';
    if (saved && !entered) action = 'Remove number';

    return <form onSubmit={submit}>
        <div className="flex flex-wrap items-center gap-3">
            <TextInput
                id="tracking_number"
                value={data.tracking_number}
                onChange={(event) => setData('tracking_number', event.target.value)}
                placeholder="PE123456789RS"
                autoComplete="off"
                aria-describedby="tracking_number_help"
                className="w-52 text-sm"
            />
            <PrimaryButton disabled={processing || (!saved && !entered)}>{processing ? 'Sending…' : action}</PrimaryButton>
        </div>
        <p id="tracking_number_help" className="mt-2 text-gray-500">From the Post Express receipt. The customer gets an email with the number and a tracking link.</p>
        <InputError role="alert" className="mt-2" message={errors.tracking_number ?? flash.error}/>
    </form>;
}
