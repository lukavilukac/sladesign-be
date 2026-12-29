<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains over 2000 video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the Laravel [Patreon page](https://patreon.com/taylorotwell).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Cubet Techno Labs](https://cubettech.com)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[Many](https://www.many.co.uk)**
- **[Webdock, Fast VPS Hosting](https://www.webdock.io/en)**
- **[DevSquad](https://devsquad.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[OP.GG](https://op.gg)**
- **[WebReinvent](https://webreinvent.com/?utm_source=laravel&utm_medium=github&utm_campaign=patreon-sponsors)**
- **[Lendio](https://lendio.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Application logs

Admins can open `/admin/log-viewer` (locally, `https://webshop.test/admin/log-viewer`)
from the **Application Logs** navigation link. Both the UI and API use the existing
`web`, `auth`, and `admin` middleware plus the package's `AuthorizeLogViewer`
middleware. The `viewLogViewer` gate uses `User::isAdmin()`, including in production.
File, folder, and bulk deletion are disabled through the package's deletion gates;
there is no separate privileged role in this application.

Opcodes Log Viewer 3.24.2 supports this application's Laravel 13 / PHP 8.5 runtime.
Configuration was published using `php artisan vendor:publish --tag=log-viewer-config`.
Assets were published using `php artisan log-viewer:publish`; Composer's
`post-autoload-dump` hook republishes them on install/update. Published assets are
generated and ignored by Git. Although 3.24.2 can serve assets directly, publishing
is retained per the [installation documentation](https://log-viewer.opcodes.io/docs/3.x/install).
If deploying with Composer scripts disabled, run `php artisan log-viewer:publish`
manually. Rebuild the admin frontend with `npm run build` and refresh configuration
and route caches using your normal deployment process after updating the code.

The viewer includes `storage/logs/*.log` and nested `.log` files, covering both
`laravel.log` and daily `laravel-YYYY-MM-DD.log` files. The PHP web process needs read
access to these files and write access to Laravel's configured cache store.
The existing logging channel remains unchanged (`stack` → `single` by default);
`daily` remains available with its existing 14-day retention setting.

Run focused access-control, daily-file reading, and deletion protection tests:

```sh
docker compose -f docker/docker-compose.yml run --rm --no-deps php php artisan test --filter=LogViewerTest
```

## Error email notifications

Laravel log events at `error`, `critical`, `alert`, or `emergency` send an email to
`babic.milos22@gmail.com` through the existing default mailer. Reported exceptions
use their class name as the subject; explicit error logs use the first 180 characters
of the message. The email includes the environment, timestamp, and a Log Viewer
search link. Exception messages, stack traces, request data, and log context are not
copied into exception emails. Do not put secrets into explicit log message titles.

Configure `ERROR_NOTIFICATIONS_ENABLED` (default `true`) and
`ERROR_NOTIFICATIONS_RECIPIENT` to override these settings. `APP_URL` must be the
correct public application URL so links work for HTTP requests and CLI jobs alike.
Use working production `MAIL_*` SMTP settings and refresh the configuration cache
after changing environment variables. Local Docker overrides SMTP to Mailpit;
inspect local messages at `http://localhost:8026` rather than in Gmail.

Sending is synchronous and does not require a queue worker. There is no throttling:
each qualifying log event sends an email. Mail errors are contained and written to
PHP's error output, without recursive notifications or retries. This cannot notify
about failures before Laravel boots, failures of the logger itself, or exceptions
Laravel intentionally does not report (for example validation errors and 404s).

## API request limits

Each address can send 60 requests a minute to the API, and 600 more that only
read the catalog. The server of the webshop reads the catalog for all visitors
from one address, so a low reading limit would break the product pages when the
shop is busy. The limits are in `RouteServiceProvider`.

Orders have their own limits: 5 a minute and 20 an hour from one address, and 5 an
hour for one email. Failed attempts count too. A blocked order returns 429 and is not
recorded in **Order Attempts**. The limits need the visitor's real address: if the API
moves behind a proxy (such as Cloudflare), set `TrustProxies` first, or all customers
share one limit.

An order is rejected with 422 when the field `subject` is filled in (the shop hides it,
so only bots do that), when a line has more than 50 pieces, or when it has over 100 lines.

## Order audit history

Spatie Activitylog 5.1.3 records order history in `activity_log`. Admins can open
**History and errors** on `/admin/orders/{id}` or **Order Attempts** at
`/admin/order-attempts`. Attempts include requests rejected by validation and
requests that rolled back before an order existed. The history does not show the steps of
creating an order (request, validation, customer, shipping, items), the successful mail
to the shop or `change_requested`; they are only in `activity_log`. Failures are always shown. Each attempt has a server UUID,
returned in the `X-Order-Attempt-Id` response header. The API still returns HTTP 201
when an order is saved, even if sending a notification fails.

Deploy with the usual dependency installation and asset build, then run:

```sh
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
```

Run migrations before accepting order traffic on the new code. There are two new
tables (`activity_log`, `order_attempts`); existing business tables are unchanged.
The creation service uses `DB::transaction`, and model audit writes participate in
that transaction. Failures are recorded after rollback with the failed phase and
completed-but-rolled-back steps. Notification delivery runs after the outermost
commit, with separate success/failure records for admin and customer mail. A mail
failure never rolls back an order or prevents attempting the other notification.
`mail_sent` means the configured mailer accepted the message, not confirmed inbox
delivery. There is no automatic retry or background queue added by this change.

The received payload is the Laravel-normalized request body before validation,
restricted to checkout business fields; nested secret fields are redacted. The
validated payload is stored separately. No auth headers, cookies, passwords, or
card details are captured. The UI is protected by the existing `auth` and `admin`
middleware. There are no audit-edit/delete routes. Payloads contain customer PII;
back up and restrict database access accordingly. No automatic pruning is scheduled;
set a retention policy before scheduling cleanup. Spatie's `activitylog:clean`
(default 365 days) removes activities, but does not prune `order_attempts` payloads.

An optional `checkout_id` UUID is sent by the storefront and stays the same until the
order succeeds. The same `checkout_id` with the same content returns the order that was
already saved (HTTP 200 instead of 201), without a second order or a second email; the
attempt gets the status `duplicate`. The key is a hash of the ID and the content in
`orders.checkout_key`, so an order changed before the retry is a new order. Each request
still receives a separate attempt ID, and supplied checkout IDs are not proof of identity.

`orders.order_number` is the number shown in emails, the admin and the storefront: 5 random
characters without vowels and look-alikes. The `id` stays internal (relations, admin URLs).
The number is not a secret and must not be enough to open an order.
Existing clients need no change. Events use the authenticated actor (with a name /
email snapshot), Guest for unauthenticated checkout, or System for background work.
The customer attached to an order is not assumed to be the authenticated actor.

Eloquent observers cover orders, order lines, modifier pivot attach/detach, shipping,
and customer contact changes. Shared customer/shipping changes appear on every
affected order. Status changes use a row lock and save their audit in the same
transaction. Use Eloquent instances and transactions for future mutations: bulk SQL,
query-builder updates/deletes, `saveQuietly`, and database cascades bypass observers.
Historical activity before this feature cannot be reconstructed. A caller wrapping
creation in its own transaction also owns persistence of the attempt itself; rolling
back that outer transaction discards it. HTTP checkout begins its attempt outside
the business transaction, so failed attempts remain visible.

Error emails and technical logs include the attempt/request correlation ID. Detailed
audit errors remain in the database after rotating log files; the technical-log link
only finds entries that still exist in the configured log files. Failures before
Laravel/middleware runs, a lost database connection, or a killed process cannot be
reliably recorded by this database-backed audit (interrupted attempts may remain
`received`/`processing`).

Focused tests exercise real commits without wrapping the test in a transaction:

```sh
docker compose -f docker/docker-compose.yml run --rm --no-deps php php artisan test --filter=OrderAuditTest
```

## Order prices

The server prices every order from the catalog (`OrderPricing`); prices sent by the storefront are only
kept in the attempt payload. Each order line must contain exactly one modifier from every modifier group
of its product. The shipping price is saved with the order. It and the free-shipping threshold must match the
storefront (`CartContext.jsx`, `countries.jsx`).

## Pickup in the shop

`delivery_method` in `orders/create` is `delivery` (default) or `pickup`. A pickup order needs no address, has no
shipping record and no delivery price, and is marked in the admin and in both emails. An address saved with an
earlier delivery stays with the customer.

## Tracking number

The admin enters the Post Express number on the order page or in the order's modal on the list. Saving it emails the customer the number, a link to the
tracking page of the Serbian post office and how to use it, and moves a pending order or one in progress to "Sent".
Saving a corrected or the same number emails it again; removing it sends nothing. If the email fails, the number stays
saved and the page says so. The tracking page ignores a number in the link, so the customer has to enter it.

## Order statuses

| Status | Meaning |
|---|---|
| Pending | A new order |
| In Progress | It is being made |
| Sent | Set by the admin or by entering a tracking number |
| Paid | Finished: the customer has the order and the shop has the money |
| Cancellation requested | The customer wants to cancel and it is not settled yet |
| Canceled | Settled: the shop has the package and the customer has the money, if it was paid |
| Failed | The customer did not take the package |

The admin changes the status on the board, in the table and on the order page, and any status can follow any other. "Cancellation
requested" needs a reason, or a note that the customer did not give one. The reason is shown on the board, in "Details" and on the
order page. It stays when the order is canceled; with any other status it is removed and is only in the order history. Changing
the status does not email the customer. Canceled and failed orders are not in the value of orders under Analytics.

The names are in the table `order_statuses` (the board) and in `resources/js/orderStatuses.js` (everything else), which also has
the colors: yellow and orange wait for the admin.

## Due date

`orders.due_date` is optional: the day when the order should be sent, delivered or picked up. The admin enters it in "Details" on the
board or on the order page, for any order. It is shown on the board and in the table, in red when it has passed and the order is still
Pending or In Progress. The customer does not see it and gets no email. In each column of the board the order that is due
first is at the top; those without a due date come after, the oldest first. The table has the same order within each status, and the
statuses follow as Pending, In Progress, Cancellation requested, Sent, Paid, Canceled, Failed.

## Orders by date

The board and the table show the orders from one day to another, both included, by the time in Belgrade. Without a choice that
is the last 45 days, with today. The choice is in the address of the page (`?from=2026-12-01&to=2026-12-29`),
so it stays after a refresh and after changing a status. The table also has the
statuses to check (`status[]=1&status[]=2`), at first Pending, In Progress, Cancellation requested and Failed. When none is checked, it shows all of them (`status=`).

## Pickup time

For a pickup order the admin enters, in "Details" on the board or on the order page, one day and the time from
and to when it can be picked up. Saving it emails the customer the day, the time, the address and the amount to pay. The time is local time in Serbia and is stored exactly as entered. The status does
not change. Saving another or the same time emails it again; removing it sends nothing. If the email fails, the time
stays saved and the page says so.

## Deleting all orders

```sh
php artisan orders:delete-all            # Only shows how many rows would be deleted
php artisan orders:delete-all --execute  # Deletes them permanently
```

It deletes the orders with their lines, addresses, attempts and history, and the orders in the visitor history. Customers,
products and the totals under Analytics stay. There is no undo, so back up the database first if the orders matter.

## Deleting a product

The admin deletes a product on the product list and restores it on "Deleted Products". Only `deleted_at` is set, so the
categories, images and translation stay. A deleted product is not in the API and cannot be ordered, but old orders and
their emails still show it. Its name and main image stay reserved for it.

## Order note

`note` in `orders/create` is optional, at most 1000 characters. It is saved on the order and shown
in the admin, the order history, and both order emails.

## Admin browser tests

The Playwright tests in `tests/e2e` run against an isolated stack with a temporary SQLite database,
temporary uploads, and its own asset build. They do not use `.env` or the local MySQL database.

```sh
docker compose -f docker/compose.e2e.yml run --rm playwright
docker compose -f docker/compose.e2e.yml down -v
```

Run `down -v` before repeating them: the tests expect an empty catalog.

## Shop statistics

The storefront sends events to `POST /api/stats` and `shop_stats` keeps only
daily totals: no visitor rows, identifiers or IP addresses. They are shown under Analytics
in the admin; orders are read from the `orders` table. The name of the link that brought a
customer comes with the order as `link` and is added to the totals of that link
(events `order` and `ordered_product`): neither the order nor its audit log remembers it.
`SHOP_URL` is the address of the storefront: events are accepted only from it and from
`sladesignshop.com`, and the links for Instagram are made from it, so set it when the shop moves
to its final domain.

A tag (`link_tags`) is the name of one campaign, the same in its links for a Story, a post, a Reel,
a DM and an ad (`utm_campaign`), which can open the home page, a category or a product. "Results by tag" and "Products by tag" are made from the totals
under that name, so they stay when the tag is deleted. `GET /api/link-tags/{name}` tells the
storefront whether a tag is in the list: only then it asks the visitor for consent to follow the
visits, which Serbian law requires (Zakon o elektronskim komunikacijama, article 160, and Zakon o zaštiti
podataka o ličnosti, article 15). The daily totals of the answers are the event `link_consent`.

## Visitors

Only after a yes the storefront sends a random UUID (`visitor`) with its events and with the order. `visitors` and
`visitor_events` then keep what that browser did in the shop and which orders it made, shown under Visitors and on
the order page in the admin. This is personal data, because the order has a name and an address. The connection with
the order is only in `visitor_events`: do not copy it to `orders` or to the audit log, where it could not be deleted.

When the visitor takes the consent back (`POST /api/visitors/forget`), when an admin deletes the history, and in any
case after 12 months, the rows are deleted and only their numbers are added to `visitor_totals` (by month, place and
tag). Rows of single visitors are not kept without the UUID: in a small shop they could be matched with an order.
Old visitors are deleted by the traffic on `POST /api/stats`, at most once an hour, so no scheduler is needed.
The question and the terms of use of the storefront promise all this: change them together, and ask for a new consent
when more is collected.
