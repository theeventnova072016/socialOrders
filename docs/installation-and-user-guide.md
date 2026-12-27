# SocialOrder installation and user guide

This guide explains how to install SocialOrder, run its two interfaces locally, and use the available workflows. SocialOrder has a Laravel application that contains the complete merchant and platform administration screens, plus a separately buildable browser frontend that calls the Laravel API.

## 1. What you need

- PHP 8.4.1 or later with `bcmath`, `ctype`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, and `xml`. Add `pdo_sqlite` if you want a SQLite local database.
- Composer 2.
- Node.js 22 or later and npm.
- MySQL 8 for a normal install, or SQLite for an isolated local preview.
- A mail transport for account verification and password reset. `MAIL_MAILER=log` is useful on a development computer; it writes links to Laravel's log instead of sending mail.

Use the PHP 8.4 executable explicitly if `php --version` reports an older version. On this machine, that command is `php8.4`.

## 2. Install the Laravel application

Run these commands from the SocialOrder project root. First create a MySQL database and a least-privilege database user, then put those database settings and a mail transport in your local `.env` file.

```sh
cd /var/www/html/socialOrder
cp .env.example .env
php8.4 /usr/local/bin/composer install
php8.4 artisan key:generate
```

Set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`. Configure `APP_URL` and the `MAIL_*` values too. Do not paste secrets into source control, this guide, or the browser frontend.

Then prepare the database and browser assets:

```sh
php8.4 artisan migrate
php8.4 artisan storage:link
npm ci
npm run build
```

Start the Laravel site:

```sh
php8.4 artisan serve --host=127.0.0.1 --port=8000
```

Open [Laravel sign in](http://127.0.0.1:8000/login) or [account registration](http://127.0.0.1:8000/register). Register the merchant owner, create the business, and verify the email address. With `MAIL_MAILER=log`, find the verification link in `storage/logs/laravel.log`.

`artisan migrate` uses the database configured in `.env`. Confirm that target before running migrations. Never use `migrate:fresh` or `db:wipe` against a database with data you need.

## 3. Run the isolated local preview

The prepared local preview uses `database/socialorder-phase3.sqlite`, selected only for these processes with environment variables. These commands do not change `.env`. Run each in its own terminal from the project root.

**Terminal 1 - Laravel backend and full admin workspace:**

```sh
cd /var/www/html/socialOrder
DB_CONNECTION=sqlite DB_DATABASE="$PWD/database/socialorder-phase3.sqlite" \
  php8.4 artisan serve --host=0.0.0.0 --port=8000
```

**Terminal 2 - database queue worker:**

```sh
cd /var/www/html/socialOrder
DB_CONNECTION=sqlite DB_DATABASE="$PWD/database/socialorder-phase3.sqlite" \
  php8.4 artisan queue:work database --sleep=1 --tries=3 --timeout=60
```

**Terminal 3 - standalone frontend:**

```sh
cd /var/www/html/socialOrder/frontend
SOCIALORDER_BACKEND_URL=http://127.0.0.1:8000 npm run dev -- --host 0.0.0.0 --port 5173
```

Open [standalone frontend](http://127.0.0.1:5173/) for its sign-in, overview, orders, customers, products, and connection status. Open [Laravel application](http://127.0.0.1:8000/login) for the full administration and operations interface. These addresses are local to this computer and are available only while the corresponding processes run.

The local administrator login for this prepared preview was shared separately with the project owner. Do not reuse local preview credentials on a public deployment. For a new install, register a normal user. Platform administrator access is provisioned separately for an existing user with `php8.4 artisan platform:admin:add user@example.com` after the command is configured for the intended database.

## 4. Frontend and backend responsibilities

| Part | Address | What it does |
| --- | --- | --- |
| Standalone frontend | `http://127.0.0.1:5173/` | Browser client with sign-in/registration, overview, API-backed orders, customers, products, and provider connection status. |
| Laravel backend | `http://127.0.0.1:8000/` | Authentication, business rules, database, permissions, API, and the complete merchant and platform administration screens. |
| Laravel API | `http://127.0.0.1:8000/api/v1` | Authenticated endpoints used by the separate frontend. The API is the authority for tenant scoping and permissions. |
| Queue worker | Terminal 2 command above | Runs queued backend jobs, including locally supported webhook processing. |

The frontend is not a second backend and does not own business data. Its API token stays in browser memory and is discarded when the page reloads or the user signs out. Some operational pages, including staff, shipments, returns, settlements, warehouses, inbox, subscriptions, and platform administration, are currently in the Laravel interface.

## 5. First use and Phase 1 workflows

1. Sign in or register an owner account and finish email verification.
2. Open **Products** and add a product, business SKU, price, and active variants. A variant has its own SKU, size, color, price, stock, and active state.
3. Open **Customers** to add or search customers. Order forms can capture a new customer too. Review possible duplicate phone numbers.
4. Open **Orders > Create order**. Select or enter a customer, delivery details, source, date, payment method, fulfilment warehouse, variants, and quantities. Add a discount or delivery charge if needed, then save.
5. Review the order and update its status or record payments when they actually occur. New orders begin pending. Stock is deducted when an order is confirmed. COD is an expected collection method; it is not money received until a payment is recorded.
6. Use the dashboard and **Reports** to review activity and export available data.

For a message-based draft, open **Orders > From message**, paste the customer's text, and choose **Extract**. The local parser suggests details and exact catalogue matches. Review all fields and explicitly save the order. Extraction is rule-based, not an AI service, and never confirms an order by itself.

## 6. Phase 2 operations

- **Staff:** The owner creates an invitation in **Staff**, assigns a role, and shares the generated link. Invitation email is not sent automatically. Roles include manager, order manager, inventory manager, and viewer. The owner can change or disable access.
- **Shipments:** On an order, record a manual courier name, tracking details, and manual status events. This records your work; it does not book a parcel or fetch courier tracking. Live courier service requires provider integration and credentials.
- **COD settlements:** In **Settlements**, enter the courier remittance period, collections, transfer, deductions, and adjustments. Review the calculated discrepancy. A settlement is separate from customer payment records and does not mark orders paid.
- **Returns and exchanges:** On an order, request the return or exchange with reason and quantities. Review and approve or reject it, then inspect received quantities. Eligible inspected quantities can be restocked. Record refunds or extra receipts separately from original order payments.

## 7. Phase 3 operations

- **Warehouses:** In **Warehouses**, add business locations, inspect stock by variant, and record audited adjustments. Create a transfer, then dispatch and receive it as each physical step happens. Dispatch subtracts from the source and receipt adds to the destination. Repeating a completed action will not move stock twice.
- **Subscriptions:** In **Subscription**, inspect the plan and request an available plan. Free plans can activate locally. Paid requests stay pending because payment processing is not connected.
- **Platform administration:** An allowlisted platform administrator can manage plans and limits, integration availability, business suspension, trials, and platform audit history at `/platform` and `/platform/plans`. This access is separate from merchant access.
- **Inbox:** Review available inbound conversations, filter by status, add private notes, and turn a text message into a reviewable order draft. Replies are disabled. There are no live conversations until a supported account is onboarded and its verified provider identifier is mapped to a business.
- **Connections:** Inspect provider status and setup prerequisites in the frontend **Connections** screen. Provider secrets are not entered into the browser.

## 8. Live integration status

No external provider accounts or credentials are configured. WhatsApp webhook verification, signed event intake, encrypted local event/message storage, tenant mapping, queue processing foundations, and inbox review are implemented for local development, but Meta onboarding and a live delivery test are still required. Instagram and Messenger are not connected. AI extraction, outbound messaging, delivery receipts, follow-up automation, and subscription payment collection are not live. Courier booking and tracking are manual only. Do not treat these as connected integrations until an authorized provider setup and real test confirm them.

## 9. Common troubleshooting

- **Address is unavailable:** Start the Laravel server and frontend in their own terminals. Check for a port conflict with `ss -ltnp | rg ':8000|:5173'`.
- **Frontend cannot reach the API:** Keep the Laravel backend on port 8000, start Vite with `SOCIALORDER_BACKEND_URL=http://127.0.0.1:8000`, and reload the browser.
- **Database connection error:** Check the active process's `DB_CONNECTION` and `DB_DATABASE` variables. For the prepared preview, the SQLite path must resolve to `database/socialorder-phase3.sqlite` from the project root.
- **Verification email missing:** On local `MAIL_MAILER=log`, inspect `storage/logs/laravel.log`. For a public service, configure a real mail transport and HTTPS.
- **Queued work does not run:** Keep the queue worker terminal running and make sure it has the same database environment as the Laravel server.
- **Static assets are stale after a production install:** Run `npm run build` in the project root. To rebuild the separate frontend, run `npm run build` in `frontend/`.

## 10. Production checklist

Use HTTPS, a production mail transport, a dedicated database account, private environment secrets, `APP_DEBUG=false`, a production `APP_KEY`, scheduled database backups, monitored queue workers, and a controlled migration process. Set the frontend API URL and Laravel `FRONTEND_URL` to the actual deployed origins. Review CORS, session, cookie, storage, and provider webhook configuration before exposing the service. Do not use local preview credentials in production.

## Further project notes

- [Installation notes](installation.md)
- [Phase 3 progress and integration status](phase-3-progress.md)
- [External provider prerequisites](phase-3-external-dependencies.md)
- [Frontend-specific instructions](../frontend/README.md)
