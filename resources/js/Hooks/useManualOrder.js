import { router, usePage } from "@inertiajs/react";
import { useState } from "react";

// The order numbers typed into a list. Only the changed ones are sent, all together.
const useManualOrder = (rows, column, routeName) => {
    const { errors } = usePage().props;
    const [typed, setTyped] = useState({});
    const [saving, setSaving] = useState(false);

    const saved = (row) => String(row[column] ?? '');
    const changedRows = rows.filter(row => row.id in typed && typed[row.id] !== saved(row));

    return {
        saving,
        changed: changedRows.length > 0,
        value: (row) => typed[row.id] ?? saved(row),
        error: (row) => errors[`orders.${row.id}`],
        change: (row, value) => setTyped(typed => ({ ...typed, [row.id]: value })),
        save: (e) => {
            e.preventDefault();
            if (saving || changedRows.length === 0) return;
            const orders = Object.fromEntries(changedRows.map(row => [row.id, typed[row.id]]));
            router.patch(route(routeName), { orders }, {
                preserveScroll: true,
                preserveState: 'errors', // Loads the list again, unless a number was refused
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            });
        },
    };
};

export default useManualOrder;
