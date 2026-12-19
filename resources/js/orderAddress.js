// An order without a shipping record is an old one, or one that the customer picks up in the shop.
export const isPickup = (order) => order.delivery_method === 'pickup';

export const orderAddress = (order) => {
    if (isPickup(order)) return 'Lično preuzimanje';

    const shipTo = order.shipping ? order.shipping : order.user;

    return shipTo.country + ', ' + shipTo.city + ', ' + shipTo.address;
};
