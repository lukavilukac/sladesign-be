import { useForm } from '@inertiajs/react';
import InputError from '@/Components/InputError.jsx';
import PrimaryButton from '@/Components/PrimaryButton.jsx';
import TextInput from '@/Components/TextInput.jsx';
import { isPickup } from '@/orderAddress.js';

export default function DueDate({order}) {
    const saved = order.due_date ?? '';
    const {data, setData, patch, processing, errors} = useForm({due_date: saved});

    const submit = (event) => {
        event.preventDefault();
        // After saving, the page starts over with the new history; after an error the input stays.
        patch(route('admin.orders.update-due-date', order.id), {preserveScroll: true, preserveState: 'errors'});
    };

    return <form onSubmit={submit}>
        <div className="flex flex-wrap items-center gap-3">
            <TextInput
                id="due_date"
                type="date"
                value={data.due_date}
                onClick={(event) => event.target.showPicker?.()} // The calendar opens from the whole field
                onChange={(event) => setData('due_date', event.target.value)}
                aria-describedby="due_date_help"
                className="text-sm"
            />
            <PrimaryButton disabled={processing || data.due_date === saved}>{saved && !data.due_date ? 'Remove date' : 'Save date'}</PrimaryButton>
        </div>
        <p id="due_date_help" className="mt-2 text-gray-500">When the order should be {isPickup(order) ? 'picked up' : 'sent or delivered'}. Only for you, the customer does not get an email.</p>
        <InputError role="alert" className="mt-2" message={errors.due_date}/>
    </form>;
}
