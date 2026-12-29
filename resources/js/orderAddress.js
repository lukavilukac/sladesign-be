// An order without a shipping record is an old one, or one that the customer picks up in the shop.
export const isPickup = (order) => order.delivery_method === 'pickup';

export const orderAddress = (order) => {
    if (isPickup(order)) return 'Lično preuzimanje';

    const shipTo = order.shipping ? order.shipping : order.user;

    return shipTo.country + ', ' + shipTo.city + ', ' + shipTo.address;
};

// '2027-01-01 16:00:00' and '19:00:00' are local time, so they are only formatted: ['1.1.2027.', '16:00–19:00']
export const pickupTime = ({pickup_ready_at: from, pickup_ready_until: until}) => {
    if (!from) return [];
    const [year, month, day] = from.slice(0, 10).split('-').map(Number);

    return [`${day}.${month}.${year}.`, until ? `${from.slice(11, 16)}–${until.slice(0, 5)}` : `od ${from.slice(11, 16)}`];
};
