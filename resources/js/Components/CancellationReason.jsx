import { useForm } from '@inertiajs/react';
import { Dialog } from '@headlessui/react';
import InputError from '@/Components/InputError.jsx';
import MainModal from '@/Components/Modals/MainModal.jsx';
import PrimaryButton from '@/Components/PrimaryButton.jsx';
import SecondaryButton from '@/Components/SecondaryButton.jsx';
import { CANCELLATION_REQUESTED } from '@/orderStatuses.js';

// The status changes together with the reason, so going back leaves the order as it was.
export default function CancellationReason({order, onClose, onSaved}) {
    const {data, setData, patch, processing, errors} = useForm({
        order_status_id: CANCELLATION_REQUESTED,
        cancellation_reason: order.cancellation_reason ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        patch(route('admin.orders.update-order-status', order.id), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                onSaved?.();
            },
        });
    };

    return <MainModal open setOpen={onClose} width="max-w-lg">
        <form onSubmit={submit}>
            <Dialog.Title className="text-base font-semibold text-gray-900">Cancellation of order {order.order_number}</Dialog.Title>
            <label htmlFor="cancellation_reason" className="mt-4 block text-sm font-medium text-gray-900">Why does the customer want to cancel?</label>
            <textarea
                id="cancellation_reason"
                data-autofocus // Read by Headless UI: the cursor is in the field when the dialog opens
                rows={3}
                maxLength={500}
                value={data.cancellation_reason}
                onChange={(event) => setData('cancellation_reason', event.target.value)}
                aria-describedby="cancellation_reason_help"
                className="mt-2 block w-full rounded-md border-gray-300 text-sm shadow-xs focus:border-indigo-500 focus:ring-indigo-500"
            />
            <p id="cancellation_reason_help" className="mt-2 text-sm text-gray-500">If the customer gave no reason, write that. The customer does not get an email.</p>
            <InputError role="alert" className="mt-2" message={errors.cancellation_reason ?? errors.order_status_id}/>
            <div className="mt-6 flex justify-end gap-3">
                <SecondaryButton onClick={onClose}>Back</SecondaryButton>
                <PrimaryButton disabled={processing || !data.cancellation_reason.trim()}>{processing ? 'Saving…' : 'Save'}</PrimaryButton>
            </div>
        </form>
    </MainModal>;
}
