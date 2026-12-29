import { test, expect } from '@playwright/test';

// Local admin created by AdminSeeder.
const admin = { email: 'pera@admin.com', password: 'test1234' };

// The link of an ad: brings one order and some visits.
const ad = { utm_source: 'ig', utm_medium: 'paid', utm_campaign: '1200001', utm_content: '3400001' };

// Each test builds on the catalog created by the previous ones.
test.describe.configure({ mode: 'serial' });

const errors = [];

test.beforeEach(async ({ page }) => {
    errors.length = 0;
    page.on('pageerror', error => errors.push(error.message));
    // Fonts and the avatar are the only external requests.
    await page.route(url => url.hostname !== 'php', route => route.abort());
});

test.afterEach(() => expect(errors).toEqual([]));

async function login(page, password = admin.password) {
    await page.goto('/login');
    await page.locator('#email').fill(admin.email);
    await page.locator('#password').fill(password);
    await page.getByRole('button', { name: 'Log in' }).click();
}

async function openAdmin(page, path) {
    await login(page);
    await expect(page).toHaveURL(/\/admin\/orders$/);
    await page.goto(path);
}

async function save(page, path) {
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page).toHaveURL(new RegExp(`${path}$`));
}

async function chooseImage(page, section, name) {
    await section.getByRole('button', { name: 'Add Image' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name }).click();
    await dialog.getByRole('button', { name: 'Done' }).click();
    await expect(dialog).toHaveCount(0);
}

async function chooseOption(page, label, name) {
    await page.getByRole('button', { name: label }).click();
    await page.getByRole('option', { name }).click();
    await page.keyboard.press('Escape');
}

async function png(page) {
    const base64 = await page.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = 400;
        canvas.height = 500;
        const context = canvas.getContext('2d');
        context.fillStyle = 'crimson';
        context.fillRect(0, 0, 400, 500);
        return canvas.toDataURL('image/png').split(',')[1];
    });
    return { name: 'test.png', mimeType: 'image/png', buffer: Buffer.from(base64, 'base64') };
}

test('login rejects a wrong password and logout ends the session', async ({ page }) => {
    await page.goto('/admin/products');
    await expect(page).toHaveURL(/\/login$/);
    await login(page, 'wrong-password');
    await expect(page.getByText('These credentials do not match our records.')).toBeVisible();
    await login(page);
    await expect(page).toHaveURL(/\/admin\/(orders|products)$/);
    await page.getByRole('link', { name: 'Log out' }).click();
    await expect(page).toHaveURL(/\/login$/);
    await page.goto('/admin/products');
    await expect(page).toHaveURL(/\/login$/);
});

for (const entity of ['product', 'category']) {
    test(`${entity} images are uploaded, cropped and deleted`, async ({ page }) => {
        await openAdmin(page, `/admin/${entity}/images`);
        const file = await png(page);
        for (const alt of [`${entity} keep`, `${entity} remove`]) {
            await page.getByRole('button', { name: 'Upload Image', exact: true }).click();
            const dialog = page.getByRole('dialog');
            await dialog.locator('#image-alt').fill(alt);
            await dialog.locator('input[type="file"]').setInputFiles(file);
            await dialog.getByRole('button', { name: 'Confirm' }).click();
            await expect(dialog).toHaveCount(0);
            await expect(page.getByText(alt, { exact: true })).toBeVisible();
        }
        const removed = page.getByRole('listitem').filter({ hasText: `${entity} remove` });
        const loaded = await removed.locator('img').evaluate(async image => { await image.decode(); return image.naturalWidth; });
        expect(loaded).toBeGreaterThan(0);
        await removed.getByRole('button', { name: 'Remove Image' }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Confirm' }).click();
        await expect(page.getByText(`${entity} remove`, { exact: true })).toHaveCount(0);
        await expect(page.getByText(`${entity} keep`, { exact: true })).toBeVisible();
    });
}

test('category is validated, created and translated', async ({ page }) => {
    await openAdmin(page, '/admin/categories/new');
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('The name field is required.')).toBeVisible();
    await page.locator('#name').fill('Šnale');
    await page.locator('#description').fill('Opis');
    await chooseImage(page, page.locator('main'), 'category keep');
    await save(page, '/admin/categories');

    await page.getByRole('row', { name: /Šnale/ }).getByRole('link').click();
    await expect(page.locator('#slug')).toHaveValue('snale');
    await page.locator('#en_name').fill('Hairpins');
    await page.locator('#en_slug').fill('hairpins');
    await page.locator('#en_description').fill('Description');
    await save(page, '/admin/categories');
});

test('modifier group and modifier are created and translated', async ({ page }) => {
    await openAdmin(page, '/admin/modifier-groups/new');
    await page.locator('#name').fill('Boja');
    await save(page, '/admin/modifier-groups');
    await page.getByRole('row', { name: /Boja/ }).getByRole('link').click();
    await page.locator('#en_name').fill('Color');
    await save(page, '/admin/modifier-groups');

    await page.goto('/admin/modifiers/new');
    await page.locator('#value').fill('Crvena');
    await page.locator('#description').fill('Opis');
    await page.locator('#price').fill('50');
    await page.locator('form button[aria-haspopup="listbox"]').click();
    await page.getByRole('option', { name: 'Boja' }).click();
    await save(page, '/admin/modifiers');
    await page.getByRole('row', { name: /Crvena/ }).getByRole('link').click();
    await page.locator('#en_value').fill('Red');
    await page.locator('#en_description').fill('Description');
    await save(page, '/admin/modifiers');
});

test('product is created with relations and then appears in the translated API', async ({ page, request }) => {
    await openAdmin(page, '/admin/products/new');
    await page.locator('#name').fill('Masna');
    await page.locator('#price').fill('2500');
    await page.locator('#description').fill('Opis');
    await chooseImage(page, page.locator('div.text-center').filter({ hasText: 'Add Main Image.' }), 'product keep');
    await chooseImage(page, page.locator('div.text-center').filter({ hasText: 'Add Gallery Images.' }), 'product keep');
    await chooseOption(page, 'Categories', 'Šnale');
    await chooseOption(page, 'Modifier Groups', 'Boja');
    await save(page, '/admin/products');

    await page.getByRole('row', { name: /Masna/ }).getByRole('link').click();
    await expect(page.getByRole('button', { name: /Šnale/ })).toBeVisible();
    await expect(page.getByRole('button', { name: /Boja/ })).toBeVisible();
    await page.locator('#en_name').fill('Bow');
    await page.locator('#en_slug').fill('bow');
    await page.locator('#en_description').fill('Description');
    await save(page, '/admin/products');

    const product = await (await request.get('/api/products/find-by-slug/bow', { headers: { Locale: 'en' } })).json();
    expect(product).toMatchObject({ name: 'Bow', modifier_groups: [{ name: 'Color', modifiers: [{ value: 'Red' }] }] });
    expect(product.product_images).toHaveLength(1);
    const category = await (await request.get('/api/products/get-by-category-slug/hairpins', { headers: { Locale: 'en' } })).json();
    expect(category.map(item => item.slug)).toEqual(['bow']);
});

test('a storefront order is priced by the server and managed by the admin', async ({ page, request }) => {
    const product = await (await request.get('/api/products/find-by-slug/masna')).json();
    const response = await request.post('/api/orders/create', { data: {
        email_address: 'kupac@example.invalid', first_name: 'Test', last_name: 'Kupac', city: 'Beograd', postal_code: '11000',
        country_name: 'Serbia', country_code: '381', phone_number: '601234567', address: 'Ulica 1', apartment: '', price: 1, note: 'Zvonite dvaput',
        order_lines: [{ product_id: product.id, quantity: 2, price: 1, modifier_ids: [product.modifier_groups[0].modifiers[0].id] }]
    } });
    expect(response.status()).toBe(201);
    const { order_number: number } = await response.json();
    expect(number).toMatch(/^[B-Z2-9]{5}$/);

    await openAdmin(page, '/admin/orders');
    const card = page.locator('li').filter({ hasText: 'Test Kupac' }); // Draggable cards have the button role
    await expect(card).toContainText('5100');
    await expect(card).toContainText(number);
    await card.getByRole('button', { name: 'Details' }).click();
    await expect(page.getByRole('dialog')).toContainText('kupac@example.invalid');
    await expect(page.getByRole('dialog')).toContainText('Boja: Crvena');
    await expect(page.getByRole('dialog')).toContainText(number);
    await expect(page.getByRole('dialog')).toContainText('Zvonite dvaput');

    await page.goto('/admin/table-orders?status=');
    const row = page.getByRole('row', { name: /Test Kupac/ });
    await expect(row.getByRole('cell').first()).toHaveText(number);
    await row.getByRole('button', { name: 'Pending' }).click();
    await page.getByRole('menuitem').getByText('Sent', { exact: true }).click();
    await expect(row.getByRole('button', { name: 'Sent' })).toBeVisible();

    await row.getByRole('link', { name: /View/ }).click();
    await expect(page.getByText(/^5100(\.00)? rsd$/).first()).toBeVisible();
    await expect(page.getByText(`Order Number: ${number}`)).toBeVisible();
    await expect(page.getByText('381601234567').first()).toBeVisible();
    await expect(page.getByText('11000', { exact: true })).toBeVisible();
    await expect(page.getByText('Zvonite dvaput', { exact: true })).toBeVisible();
    await expect(page.getByText(/^2 × Masna/)).toBeVisible();
    await expect(page.getByText('550 rsd', { exact: true })).toBeVisible();
    await expect(page.getByText('5650 rsd', { exact: true })).toBeVisible();
    await expect(page.getByLabel('Order history').getByText('Order updated')).toBeVisible();
});

test('a pickup order is clearly marked in the admin', async ({ page, request }) => {
    const product = await (await request.get('/api/products/find-by-slug/masna')).json();
    const response = await request.post('/api/orders/create', { data: {
        email_address: 'preuzimanje@example.invalid', first_name: 'Licno', last_name: 'Preuzima', delivery_method: 'pickup', link: ad,
        country_name: 'Serbia', country_code: '381', phone_number: '607654321', price: 1,
        order_lines: [{ product_id: product.id, quantity: 1, price: 1, modifier_ids: [product.modifier_groups[0].modifiers[0].id] }]
    } });
    expect(response.status()).toBe(201);

    await openAdmin(page, '/admin/orders');
    const card = page.locator('li').filter({ hasText: 'Licno Preuzima' });
    await expect(card).toContainText('Lično preuzimanje');
    await card.getByRole('link', { name: 'View full' }).click();
    await expect(page).toHaveURL(/\/admin\/orders\/\d+$/);
    await expect(page.getByLabel('Order history')).toBeVisible();
    await page.goto('/admin/table-orders?status=');
    const row = page.getByRole('row', { name: /Licno Preuzima/ });
    await expect(row).toContainText('Lično preuzimanje');
    await row.getByRole('link', { name: /View/ }).click();
    await expect(page.getByText('Lično preuzimanje', { exact: true })).toBeVisible();
    await expect(page.getByText('381607654321').first()).toBeVisible();
    await expect(page.getByText('0 rsd', { exact: true })).toBeVisible();
    await expect(page.getByLabel('Tracking Number')).toHaveCount(0); // Nothing is sent

    const time = page.getByLabel('Pickup at');
    const saveTime = page.getByRole('button', { name: 'Save and email customer' });
    const emails = page.getByLabel('Order history').getByText('Email accepted by mailer');
    await expect(emails).toHaveCount(1); // Order confirmation; the mail to the shop is not shown
    await expect(saveTime).toBeDisabled();

    const from = page.getByLabel('Pickup from');
    const until = page.getByLabel('Pickup to');
    await time.fill('2020-01-01');
    await expect(saveTime).toBeDisabled(); // The time is missing
    await from.selectOption('16:00');
    await expect(until).toHaveValue('19:00');
    await expect(until.locator('option').nth(1)).toHaveText('16:30'); // Only after the start
    await saveTime.click();
    await expect(page.getByRole('alert')).toContainText('This date has passed.');
    await expect(time).toHaveValue('2020-01-01');

    await time.fill('2099-12-25');
    await until.selectOption('18:30');
    await saveTime.click();
    await expect(page.getByText('Pickup time emailed to the customer!')).toBeVisible();
    await expect(time).toHaveValue('2099-12-25');
    await expect(from).toHaveValue('16:00');
    await expect(until).toHaveValue('18:30');
    await expect(page.getByRole('alert')).toHaveCount(0);
    await expect(emails).toHaveCount(2);

    await page.getByRole('button', { name: 'Email again' }).click();
    await expect(emails).toHaveCount(3);
    await time.fill('');
    await page.getByRole('button', { name: 'Remove time' }).click();
    await expect(page.getByText('Pickup time removed!')).toBeVisible();
    await expect(emails).toHaveCount(3);
});

test('a tracking number is checked, emailed to the customer and can be removed', async ({ page, request }) => {
    const product = await (await request.get('/api/products/find-by-slug/masna')).json();
    const response = await request.post('/api/orders/create', { data: {
        email_address: 'posiljka@example.invalid', first_name: 'Prati', last_name: 'Posiljku', city: 'Beograd', postal_code: '11000',
        country_name: 'Serbia', country_code: '381', phone_number: '601112222', address: 'Ulica 2', apartment: '', price: 1,
        order_lines: [{ product_id: product.id, quantity: 1, price: 1, modifier_ids: [product.modifier_groups[0].modifiers[0].id] }]
    } });
    expect(response.status()).toBe(201);

    await openAdmin(page, '/admin/table-orders?status=');
    await page.getByRole('row', { name: /Prati Posiljku/ }).getByRole('link', { name: /View/ }).click();
    const number = page.getByLabel('Tracking Number');
    const saveNumber = page.getByRole('button', { name: 'Save and email customer' });
    const history = page.getByLabel('Order history');
    const emails = history.getByText('Email accepted by mailer');
    await expect(page.getByLabel('Pickup at')).toHaveCount(0); // This order is delivered
    await expect(page.getByRole('button', { name: 'Pending' })).toBeVisible();
    await expect(emails).toHaveCount(1); // Order confirmation; the mail to the shop is not shown
    await expect(saveNumber).toBeDisabled();

    await number.fill('PE12345');
    await saveNumber.click();
    await expect(page.getByRole('alert')).toContainText('Enter the 13 characters');
    await expect(number).toHaveValue('PE12345');
    await expect(page.getByRole('button', { name: 'Pending' })).toBeVisible();

    await number.fill('pe 123456789 rs');
    await number.press('Enter');
    await expect(page.getByText('Tracking number emailed to the customer!')).toBeVisible();
    await expect(number).toHaveValue('PE123456789RS');
    await expect(history.getByText('customer email · tracking number')).toHaveCount(2); // Sending and accepted
    await expect(page.getByRole('alert')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Sent' })).toBeVisible();
    await expect(emails).toHaveCount(2);

    await page.getByRole('button', { name: 'Email again' }).click();
    await expect(emails).toHaveCount(3);
    await number.fill('');
    await page.getByRole('button', { name: 'Remove number' }).click();
    await expect(page.getByText('Tracking number removed!')).toBeVisible();
    await expect(saveNumber).toBeDisabled();
    await expect(emails).toHaveCount(3);
});

test('the modal on the order list emails a tracking number or a pickup time', async ({ page, request }) => {
    const product = await (await request.get('/api/products/find-by-slug/masna')).json();
    const order = { country_name: 'Serbia', country_code: '381', phone_number: '603334444', price: 1,
        order_lines: [{ product_id: product.id, quantity: 1, price: 1, modifier_ids: [product.modifier_groups[0].modifiers[0].id] }] };
    for (const data of [
        { ...order, email_address: 'modal1@example.invalid', first_name: 'Modal', last_name: 'Dostava', city: 'Beograd', postal_code: '11000', address: 'Ulica 3', apartment: '' },
        { ...order, email_address: 'modal2@example.invalid', first_name: 'Modal', last_name: 'Preuzima', delivery_method: 'pickup' }
    ]) expect((await request.post('/api/orders/create', { data })).status()).toBe(201);

    await openAdmin(page, '/admin/orders');
    const dialog = page.getByRole('dialog');
    const open = name => page.locator('li').filter({ hasText: name }).getByRole('button', { name: 'Details' }).click();
    const column = title => page.locator('div.bg-gray-100').filter({ has: page.getByRole('heading', { name: title, exact: true }) });

    await open('Modal Dostava');
    await expect(dialog.getByLabel('Pickup at')).toHaveCount(0);
    await dialog.getByLabel('Tracking Number').fill('PE1');
    await dialog.getByRole('button', { name: 'Save and email customer' }).click();
    await expect(dialog.getByRole('alert')).toContainText('Enter the 13 characters');
    await dialog.getByLabel('Tracking Number').fill('PE 123456789 RS');
    await dialog.getByRole('button', { name: 'Save and email customer' }).click();
    await expect(page.getByText('Tracking number emailed to the customer!')).toBeVisible();
    await expect(page).toHaveURL(/\/admin\/orders$/);
    await expect(dialog).toHaveCount(0);
    await expect(column('Sent')).toContainText('Modal Dostava'); // The list is loaded again
    await open('Modal Dostava');
    await expect(dialog.getByLabel('Tracking Number')).toHaveValue('PE123456789RS');
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);

    await open('Modal Preuzima');
    await expect(dialog.getByLabel('Tracking Number')).toHaveCount(0);
    await dialog.getByLabel('Pickup at').fill('2099-12-25');
    await dialog.getByLabel('Pickup from').selectOption('16:00');
    await dialog.getByRole('button', { name: 'Save and email customer' }).click();
    await expect(page.getByText('Pickup time emailed to the customer!')).toBeVisible();
    await expect(page).toHaveURL(/\/admin\/orders$/);
    await expect(column('Pending')).toContainText('25.12.2099.16:00–19:00');
    await open('Modal Preuzima');
    await expect(dialog.getByLabel('Pickup at')).toHaveValue('2099-12-25');
    await expect(dialog.getByLabel('Pickup to')).toHaveValue('19:00');
    await expect(dialog.getByRole('button', { name: 'Email again' })).toBeVisible();
});

test('a cancellation needs a reason, which stays with a canceled order', async ({ page }) => {
    const statuses = ['Pending', 'In Progress', 'Sent', 'Paid', 'Cancellation requested', 'Canceled', 'Failed'];
    const dialog = page.getByRole('dialog');
    const reason = dialog.getByLabel('Why does the customer want to cancel?');
    const status = name => page.getByRole('button', { name, exact: true });

    await openAdmin(page, '/admin/table-orders?status=');
    const row = page.getByRole('row', { name: /Modal Preuzima/ });
    await row.getByRole('button', { name: 'Pending' }).click();
    await expect(page.getByRole('menuitem')).toHaveText(statuses);
    await expect(page.getByRole('menuitem').last()).toBeInViewport({ ratio: 1 }); // Not cut off by the table, although it is the last row
    await page.getByRole('menuitem', { name: 'Cancellation requested' }).click();
    await expect(reason).toBeFocused();
    await page.keyboard.type('   ');
    await expect(dialog.getByRole('button', { name: 'Save' })).toBeDisabled();
    await dialog.getByRole('button', { name: 'Back' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(row.getByRole('button', { name: 'Pending' })).toBeVisible();
    for (const [from, to] of [['Pending', 'Sent'], ['Sent', 'Pending']]) { // The message is the same both times
        await row.getByRole('button', { name: from }).click();
        await page.getByRole('menuitem', { name: to, exact: true }).click();
        await expect(row.getByRole('button', { name: to })).toBeVisible();
    }

    await row.getByRole('link', { name: /View/ }).click();
    const change = name => page.getByLabel('Order history').getByRole('row', { name: `order_status_id ${name}`, exact: true });
    await status('Pending').click();
    await page.getByRole('menuitem', { name: 'In Progress' }).click();
    await expect(change('Pending In Progress')).toBeVisible();
    await status('In Progress').click();
    await page.getByRole('menuitem', { name: 'Cancellation requested' }).click();
    await reason.fill('Pogresna boja');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(status('Cancellation requested')).toBeVisible();
    await expect(page).toHaveURL(/\/admin\/orders\/\d+$/); // Stays on the order
    await expect(page.getByText('Pogresna boja', { exact: true })).toBeVisible();
    await expect(change('In Progress Cancellation requested')).toBeVisible();

    await page.goto('/admin/orders');
    await expect(page.locator('main div.border-t-4 h3')).toHaveText(statuses);
    const column = title => page.locator('div.bg-gray-100').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
    const card = page.locator('li').filter({ hasText: 'Modal Preuzima' });
    const move = async title => {
        await card.scrollIntoViewIfNeeded();
        const from = await card.boundingBox();
        const to = await column(title).boundingBox();
        await page.mouse.move(from.x + 20, from.y + 15);
        await page.mouse.down();
        await page.mouse.move(from.x + 40, from.y + 25, { steps: 5 });
        await page.mouse.move(to.x + to.width / 2, to.y + 110, { steps: 15 });
        await page.mouse.up();
    };
    await expect(column('Cancellation requested')).toContainText('Pogresna boja');
    await card.getByRole('button', { name: 'Details' }).click();
    await expect(dialog).toContainText('Pogresna boja');
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);

    await move('Canceled');
    await expect(page.getByText(/^Order .{5} updated!$/)).toBeVisible();
    await expect(column('Canceled')).toContainText('Pogresna boja');
    await move('Paid'); // The order goes on, so there is no reason any more
    await expect(column('Paid')).toContainText('Modal Preuzima');
    await expect(card).not.toContainText('Pogresna boja');

    await move('Cancellation requested');
    await expect(reason).toBeFocused();
    await expect(reason).toHaveValue('');
    await dialog.getByRole('button', { name: 'Back' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(column('Paid')).toContainText('Modal Preuzima');
    await move('Cancellation requested');
    await reason.fill('Predugo ceka');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(column('Cancellation requested')).toContainText('Predugo ceka');
});

test('orders are shown by date, without a choice of the last 45 days', async ({ page }) => {
    const today = new Date().toLocaleDateString('sv', { timeZone: 'Europe/Belgrade' });
    const first = new Date(Date.parse(today) - 44 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10);
    const from = page.getByLabel('From', { exact: true });
    const to = page.getByLabel('to', { exact: true });
    const show = page.getByRole('button', { name: 'Show', exact: true });
    const row = page.getByRole('row', { name: /Modal Dostava/ });

    await openAdmin(page, '/admin/orders');
    for (const [path, order] of [['/admin/table-orders?status=', row], ['/admin/orders', page.locator('li').filter({ hasText: 'Modal Dostava' })]]) {
        await page.goto(path);
        await expect(from).toHaveValue(first);
        await expect(to).toHaveValue(today);
        await expect(order).toBeVisible();
        await from.fill('2020-01-01');
        await to.fill('2020-01-31');
        const loaded = page.waitForResponse(response => response.url().includes('/orders/all'));
        await show.click();
        await loaded;
        await expect(page).toHaveURL(/from=2020-01-01.*&to=2020-01-31$/);
        await expect(to).toHaveValue('2020-01-31');
        await expect(order).toHaveCount(0);
    }

    await page.goto('/admin/table-orders?from=2020-01-01&to=2020-01-31&status=');
    await expect(page.getByText('No orders with these dates and statuses.')).toBeVisible();
    await to.fill(today);
    await show.click();
    await expect(row).toBeVisible();
    for (const [before, after] of [['Sent', 'Paid'], ['Paid', 'Sent']]) { // The chosen days stay
        await row.getByRole('button', { name: before }).click();
        await page.getByRole('menuitem', { name: after, exact: true }).click();
        await expect(row.getByRole('button', { name: after })).toBeVisible();
        await expect(page).toHaveURL(/from=2020-01-01/);
        await expect(from).toHaveValue('2020-01-01');
    }
    await row.getByRole('link', { name: /View/ }).click();
    await page.getByRole('link', { name: 'Back', exact: true }).click();
    await expect(page).toHaveURL(/table-orders\?from=2020-01-01/);
    await expect(row).toBeVisible();
});

test('the table shows the checked statuses, without a choice those that are not settled', async ({ page }) => {
    const rows = page.locator('tbody tr');
    const boxes = page.getByRole('group', { name: 'Status' }).getByRole('checkbox');
    const box = name => page.getByRole('checkbox', { name, exact: true });
    const show = page.getByRole('button', { name: 'Show', exact: true });
    const checked = async names => {
        await expect(boxes).toHaveCount(7);
        for (const name of ['Pending', 'In Progress', 'Sent', 'Paid', 'Cancellation requested', 'Canceled', 'Failed']) {
            await expect(box(name)).toBeChecked({ checked: names.includes(name) });
        }
    };

    await openAdmin(page, '/admin/table-orders');
    await checked(['Pending', 'In Progress', 'Cancellation requested', 'Failed']);
    await expect(rows).toHaveCount(2);
    await expect(rows).toContainText(['Licno Preuzima', 'Modal Preuzima']);

    await box('Pending').uncheck();
    await box('Sent').check();
    await show.click();
    await checked(['In Progress', 'Sent', 'Cancellation requested', 'Failed']);
    await expect(rows.filter({ hasText: 'Licno Preuzima' })).toHaveCount(0);
    await expect(rows.filter({ hasText: 'Modal Dostava' })).toHaveCount(1);

    for (const name of ['In Progress', 'Sent', 'Failed']) await box(name).uncheck();
    await box('Pending').check();
    await show.click();
    await expect(rows).toHaveCount(2);
    await checked(['Pending', 'Cancellation requested']);
    await rows.filter({ hasText: 'Licno Preuzima' }).getByRole('button', { name: 'Pending' }).click();
    await page.getByRole('menuitem', { name: 'In Progress' }).click();
    await expect(rows).toHaveCount(1); // It now has a status that is not checked
    await expect(rows).toContainText('Modal Preuzima');
    await checked(['Pending', 'Cancellation requested']);

    await box('Pending').uncheck();
    await box('Cancellation requested').uncheck();
    await show.click();
    await expect(rows).toHaveCount(5); // Nothing checked is everything
    await expect(rows).toContainText(['Licno Preuzima', 'Modal Preuzima', 'Test Kupac', 'Prati Posiljku', 'Modal Dostava']); // By status, then the oldest first
    await checked(['Pending', 'In Progress', 'Sent', 'Paid', 'Cancellation requested', 'Canceled', 'Failed']);
    await rows.filter({ hasText: 'Licno Preuzima' }).getByRole('button', { name: 'In Progress' }).click();
    await page.getByRole('menuitem', { name: 'Pending' }).click();
    await expect(rows.getByRole('button', { name: 'Pending' })).toBeVisible();
});

test('a due date is entered, shown and removed', async ({ page }) => {
    const dialog = page.getByRole('dialog');
    const card = page.locator('li').filter({ hasText: 'Licno Preuzima' });
    const row = page.getByRole('row', { name: /Licno Preuzima/ });

    await openAdmin(page, '/admin/orders');
    for (const [date, color] of [['2099-12-25', /text-gray-900/], ['2020-01-05', /text-red-700/]]) { // The second one is late
        await card.getByRole('button', { name: 'Details' }).click();
        await expect(dialog.getByRole('button', { name: 'Save date' })).toBeDisabled();
        await dialog.getByLabel('Due Date').fill(date);
        await dialog.getByRole('button', { name: 'Save date' }).click();
        await expect(card.getByText(`Due ${date}`)).toHaveClass(color);
    }

    const sent = page.locator('li').filter({ hasText: 'Modal Dostava' });
    await sent.getByRole('button', { name: 'Details' }).click();
    await dialog.getByLabel('Due Date').fill('2019-01-05');
    await dialog.getByRole('button', { name: 'Save date' }).click();
    await expect(sent.getByText('Due 2019-01-05')).toHaveClass(/text-gray-900/); // Sent, so not late

    await page.goto('/admin/table-orders?status=');
    await expect(row).toContainText('2020-01-05');
    // The status goes before the due date, the due date before the age
    await expect(page.locator('tbody tr')).toContainText(['Licno Preuzima', 'Modal Preuzima', 'Modal Dostava', 'Test Kupac', 'Prati Posiljku']);
    await row.getByRole('link', { name: /View/ }).click();
    await expect(page.getByLabel('Due Date')).toHaveValue('2020-01-05');
    await page.getByLabel('Due Date').fill('');
    await page.getByRole('button', { name: 'Remove date' }).click();
    await expect(page.getByText('Due date removed!')).toBeVisible();
    await expect(page.getByLabel('Due Date')).toHaveValue('');
    await expect(page.getByLabel('Order history').getByRole('row', { name: 'due_date "2020-01-05" null' })).toBeVisible();
});

test('an image in use and a file that is not an image are rejected', async ({ page }) => {
    await openAdmin(page, '/admin/product/images');
    await page.locator('main input[type="file"]').setInputFiles({ name: 'a.txt', mimeType: 'text/plain', buffer: Buffer.from('text') });
    await page.getByRole('button', { name: 'Upload', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('must be an image');
    await page.getByRole('listitem').filter({ hasText: 'product keep' }).getByRole('button', { name: 'Remove Image' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm' }).click();
    await expect(page.getByRole('alert')).toContainText('main image of a product');
    await expect(page.getByText('product keep', { exact: true })).toBeVisible();
});

test('a product is deleted, stays in old orders and is restored', async ({ page, request }) => {
    await openAdmin(page, '/admin/products');
    const row = page.getByRole('row', { name: /Masna/ });
    page.once('dialog', dialog => dialog.dismiss());
    await row.getByRole('button', { name: 'Delete' }).click();
    await expect(row).toBeVisible();
    page.once('dialog', dialog => dialog.accept());
    await row.getByRole('button', { name: 'Delete' }).click();
    await expect(page.getByText('Product MASNA deleted!')).toBeVisible();
    await expect(row).toHaveCount(0);
    expect((await request.get('/api/products/find-by-slug/masna')).status()).toBe(404);
    expect((await request.get('/api/products/find-by-slug/bow', { headers: { Locale: 'en' } })).status()).toBe(404);

    await page.goto('/admin/orders');
    await page.locator('li').filter({ hasText: 'Test Kupac' }).getByRole('button', { name: 'Details' }).click();
    await expect(page.getByRole('dialog')).toContainText('2 × Masna');

    await page.goto('/admin/products');
    await page.getByRole('link', { name: 'Deleted Products' }).click();
    await expect(page).toHaveURL(/\/admin\/deleted-products$/);
    await row.getByRole('button', { name: 'Restore' }).click();
    await expect(page.getByText('Product MASNA restored!')).toBeVisible();
    await expect(page.getByText('There are no deleted products.')).toBeVisible();
    expect((await request.get('/api/products/find-by-slug/masna')).status()).toBe(200);
    await page.goto('/admin/products');
    await expect(row).toBeVisible();
});

test('products and categories are put in order with numbers', async ({ page, request }) => {
    await openAdmin(page, '/admin/categories/new');
    await page.locator('#name').fill('Trake');
    await page.locator('#description').fill('Opis');
    await chooseImage(page, page.locator('main'), 'category keep');
    await save(page, '/admin/categories');
    await page.goto('/admin/products/new');
    await page.locator('#name').fill('Traka');
    await page.locator('#price').fill('900');
    await page.locator('#description').fill('Opis');
    await chooseImage(page, page.locator('div.text-center').filter({ hasText: 'Add Main Image.' }), 'product keep');
    await save(page, '/admin/products');

    for (const [entity, label, older, newer] of [['categories', 'Order', 'Šnale', 'Trake'], ['products', 'Order trending', 'Masna', 'Traka']]) {
        await page.goto(`/admin/${entity}`);
        const rows = page.locator('tbody tr');
        const saveOrder = page.getByRole('button', { name: 'Save order' });
        const number = name => page.getByLabel(`${label}, ${name}`, { exact: true });
        await expect(rows.first()).toContainText(newer); // The last updated one
        await expect(saveOrder).toBeDisabled();

        await number(older).fill('0'); // The browser refuses it
        await saveOrder.click();
        await expect(rows.first()).toContainText(newer);
        await number(older).fill('1');
        await saveOrder.click();
        await expect(page.getByText(`Order of ${entity} saved!`)).toBeVisible();
        await expect(rows.first()).toContainText(older);
        await expect(number(older)).toHaveValue('1');
        await expect(number(newer)).toHaveValue('');
        await expect(saveOrder).toBeDisabled();
        expect((await (await request.get(`/api/${entity}`)).json()).map(item => item.name)).toEqual([older, newer]);

        await number(older).fill('');
        await number(older).press('Enter');
        await expect(rows.first()).toContainText(newer);
        await expect(number(older)).toHaveValue('');
    }
    await expect(page.getByText('Trending', { exact: true })).toHaveCount(2);
});

test('order attempts can be filtered', async ({ page }) => {
    await openAdmin(page, '/admin/order-attempts');
    await page.getByLabel('Attempt status').selectOption('created');
    await page.getByRole('button', { name: 'Filter' }).click();
    await expect(page).toHaveURL(/status=created/);
    await expect(page.locator('tbody a').nth(1)).toHaveText(/^[B-Z2-9]{5}$/);
    await page.locator('tbody a').first().click();
    await expect(page.getByRole('heading', { name: /^Attempt / })).toBeVisible();
    await expect(page.getByRole('link', { name: /^Open order [B-Z2-9]{5}$/ })).toBeVisible();
    await page.goto('/admin/order-attempts?status=failed');
    await expect(page.getByText('No attempts found.')).toBeVisible();
});

test('analytics shows what the shop has counted and what each tag brought', async ({ page, request }) => {
    const product = await (await request.get('/api/products/find-by-slug/masna')).json();
    const count = async data => expect((await request.post('/api/stats', {
        data: JSON.stringify(data),
        headers: { 'Content-Type': 'text/plain', Origin: 'http://shop.example.invalid', 'User-Agent': 'Mozilla/5.0 (iPhone) Mobile' }
    })).status()).toBe(204);
    for (let i = 0; i < 3; i++) await count({ event: 'visit', ...ad });
    await count({ event: 'visit', referrer: 'www.google.com' });
    await count({ event: 'view_product', product_id: product.id });
    await count({ event: 'add_to_cart', product_id: product.id, detail: 'card', ...ad });

    await openAdmin(page, '/admin/orders');
    await page.getByRole('link', { name: 'Analytics' }).click();
    await expect(page.getByRole('table', { name: 'Where visits come from' }).getByRole('row', { name: 'Instagram ad 3 3' })).toBeVisible();
    const rows = name => page.getByRole('table', { name }).getByRole('row');
    await expect(rows('Results by tag').nth(1)).toHaveAccessibleName('1200001 Not in your list of tags 3 1 2.550 1 0');
    await expect(rows('Results by tag').nth(2)).toHaveAccessibleName('Instagram ad, ad 3400001 3 1 2.550 1 0');
    await expect(rows('Products by tag').nth(1)).toHaveAccessibleName('1200001 Not in your list of tags 1 1');
    await expect(rows('Products by tag').nth(2)).toHaveAccessibleName('Masna 1 1');
    await expect(page.getByRole('table', { name: 'Products' }).getByRole('row', { name: /^Masna 1 1 \d+$/ })).toBeVisible();
    await expect(page.getByText('Button on a product card')).toBeVisible();

    await page.getByRole('navigation', { name: 'Period' }).getByRole('link', { name: 'Today' }).click();
    await expect(page.getByRole('link', { name: 'Today' })).toHaveAttribute('aria-current', 'page');
    await page.getByLabel('From', { exact: true }).fill('2026-01-01');
    await page.getByLabel('To', { exact: true }).fill('2026-01-31');
    await page.getByRole('button', { name: 'Show' }).click();
    await expect(page.getByText('No visits in this period yet.')).toBeVisible();
});

test('a tag gives the links for a Story, a post, a Reel, a DM and an ad', async ({ page, request }) => {
    const isValid = async name => (await (await request.get(`/api/link-tags/${name}`)).json()).valid;
    const link = place => page.getByText(`http://shop.example.invalid/?utm_source=instagram&utm_medium=${place}`, { exact: true });
    const add = async name => {
        await page.getByLabel('New tag').fill(name);
        await page.getByRole('button', { name: 'Add tag' }).click();
    };
    expect(await isValid('novogodisnje-masne-djurdja')).toBe(false);

    await openAdmin(page, '/admin/analytics');
    await add('!');
    await expect(page.getByRole('alert')).toHaveText('Use letters or numbers in the tag.');
    await add(' Novogodišnje mašne, Đurđa! ');
    await expect(page.getByText('Tag novogodisnje-masne-djurdja added!')).toBeVisible();
    await expect(page.getByRole('alert')).toHaveCount(0);
    await expect(page.getByLabel('New tag')).toHaveValue('');
    for (const place of ['story', 'post', 'reel', 'dm']) await expect(link(`${place}&utm_campaign=novogodisnje-masne-djurdja`)).toBeVisible();
    await expect(page.getByText('utm_source={{site_source_name}}&utm_medium=paid&utm_campaign=novogodisnje-masne-djurdja&utm_content={{ad.id}}', { exact: true })).toBeVisible();
    await expect(link('bio')).toBeVisible();
    expect(await isValid('novogodisnje-masne-djurdja')).toBe(true);

    for (const [name, path] of [['Šnale', '/kategorije/snale'], ['Masna', '/proizvod/masna'], ['Home page', '/']]) {
        await page.getByLabel('Links open').selectOption({ label: name });
        const address = `http://shop.example.invalid${path}`;
        for (const place of ['story', 'post', 'reel', 'dm']) {
            await expect(page.getByText(`${address}?utm_source=instagram&utm_medium=${place}&utm_campaign=novogodisnje-masne-djurdja`, { exact: true })).toBeVisible();
        }
        await expect(page.getByText(`${address}?utm_source=instagram&utm_medium=bio`, { exact: true })).toBeVisible();
        await expect(page.getByText(address, { exact: true })).toBeVisible(); // For an ad
    }

    await add('novogodišnje mašne đurđa');
    await expect(page.getByRole('alert')).toHaveText('You already have this tag.');
    await add('1200001'); // The name that an ad already uses
    await expect(page.getByText('Tag 1200001 added!')).toBeVisible();
    await expect(page.getByRole('table', { name: 'Results by tag' }).getByRole('row').nth(1)).toHaveAccessibleName('1200001 3 1 2.550 1 0');
    await expect(link('reel&utm_campaign=1200001')).toBeVisible(); // The newest tag is open
    await expect(link('reel&utm_campaign=novogodisnje-masne-djurdja')).toBeHidden();

    page.once('dialog', dialog => dialog.dismiss());
    await page.getByRole('button', { name: 'Delete tag: 1200001' }).click();
    expect(await isValid('1200001')).toBe(true);
    page.once('dialog', dialog => dialog.accept());
    await page.getByRole('button', { name: 'Delete tag: 1200001' }).click();
    await expect(page.getByText('Tag 1200001 deleted!')).toBeVisible();
    await expect(page.getByRole('table', { name: 'Results by tag' }).getByRole('row').nth(1)).toHaveAccessibleName('1200001 Not in your list of tags 3 1 2.550 1 0');
    expect(await isValid('1200001')).toBe(false);
});

test('a visitor who accepted is shown with the history and deleted, only the numbers stay', async ({ page, request }) => {
    const product = await (await request.get('/api/products/find-by-slug/masna')).json();
    const visitor = 'a3f9c1d2-0000-4000-8000-000000000001';
    const story = { utm_source: 'instagram', utm_medium: 'story', utm_campaign: '1200001', visitor };
    for (const event of [
        { event: 'link_consent', detail: 'yes', product_id: product.id },
        { event: 'add_to_cart', product_id: product.id, detail: 'product' },
        { event: 'checkout_error', detail: 'server' }
    ]) expect((await request.post('/api/stats', {
        data: JSON.stringify({ ...event, ...story }),
        headers: { 'Content-Type': 'text/plain', Origin: 'http://shop.example.invalid', 'User-Agent': 'Mozilla/5.0 (iPhone) Mobile' }
    })).status()).toBe(204);

    await openAdmin(page, '/admin/analytics');
    await page.getByRole('table', { name: 'Results by tag' }).getByRole('link', { name: '1200001' }).click();
    await expect(page.getByText('No visitors found.')).toBeVisible(); // Nobody who accepted has ordered yet
    await expect(page.getByLabel('Tag')).toHaveValue('1200001');
    await page.getByLabel('Show').selectOption('left');
    await page.getByRole('button', { name: 'Filter' }).click();
    const row = page.getByRole('table', { name: 'Visitors', exact: true }).getByRole('row').nth(1);
    await expect(row).toHaveAccessibleName(/^#A3F9C1 Instagram Story ?1200001 None .+ 1 1$/);

    await row.getByRole('link', { name: '#A3F9C1' }).click();
    const steps = page.getByRole('table', { name: 'History' }).getByRole('row');
    await expect(steps.getByRole('cell').nth(1)).toHaveText('Came by: Instagram Story, tag 1200001');
    await expect(steps.nth(2)).toContainText('Opened the product Masna');
    await expect(steps.nth(3)).toContainText('Added to cart Masna');
    await expect(steps.nth(4)).toContainText('The order was not sent: error on the server');

    page.once('dialog', dialog => dialog.dismiss());
    await page.getByRole('button', { name: 'Delete history' }).click();
    await expect(steps).toHaveCount(5);
    page.once('dialog', dialog => dialog.accept());
    await page.getByRole('button', { name: 'Delete history' }).click();
    await expect(page.getByText('History of visitor #A3F9C1 deleted!')).toBeVisible();
    await expect(page.getByText('No visitors found.')).toBeVisible();
    await expect(page.getByRole('table', { name: 'All visitors together' }).getByRole('row').nth(1)).toHaveAccessibleName(/Instagram Story ?1200001 1 0 1 1 -$/);
});
