# SocialOrder user guide

This guide covers the local SocialOrder website and the features delivered across Phases 1, 2, and 3. The Laravel application is the complete working interface. The separate Vite frontend is a lightweight sign-in and API overview; some links from it open the full Laravel tools.

## Open the running local application

- [Laravel application sign-in](http://127.0.0.1:8000/login) — use this for the complete application.
- [Separate frontend](http://127.0.0.1:5173/) — sign in here for the API-backed overview, orders, customers, products, and connection status.
- [Create an account](http://127.0.0.1:8000/register) — register a user and business before first use.

These are local development links. They work on this computer while the app servers are running; they are not public hosting links.

The local app uses an isolated SQLite database at `database/socialorder-phase3.sqlite`. The MySQL settings in the existing `.env` currently reject the configured login. This preview uses SQLite through command-line environment overrides and does not modify `.env` or the existing databases.

### Local administrator account

Use this same account in the Laravel app and separate frontend:

- Email: `admin@socialorder.local`
- Password: `SO-LocalAdmin!2026`
- Laravel app: [http://127.0.0.1:8000/login](http://127.0.0.1:8000/login)
- Separate frontend: [http://127.0.0.1:5173/](http://127.0.0.1:5173/)

The account owns the local **SocialOrder Admin Workspace** business and is on the platform administrator allowlist, so it can open `/platform`. These credentials exist only in the local SQLite preview database; do not reuse them on a public deployment.

## Sign in and first setup

1. Sign in with the local administrator account above, or choose **Create account** to create another merchant account.
2. For a new account, enter your name, business name, email, and password.
3. If email verification is required, follow the link in the configured mail transport. With `MAIL_MAILER=log`, the local verification link is written to `storage/logs/laravel.log`.
4. Add at least one active product variant before creating an order. A variant needs a size and color, price, and starting stock.

## Phase 1: daily order management

### Products and variants

Open **Products** and add a product with a unique business SKU, name, price, and one or more variants. Variants hold their own SKU, size, color, price, stock, and active state. Only active products and variants can be selected for new orders.

### Customers

Open **Customers** to create or search customer records. You can also enter new customer details from an order form. A repeated phone number is surfaced for review to reduce accidental duplicate customers. Customer pages include purchase history and a repeat-order draft action.

### Orders

1. Open **Orders → Create order**.
2. Choose an existing customer or enter customer and delivery details.
3. Select the source, order date, payment method, fulfilment warehouse, product variants, and quantities.
4. Add discount or delivery charges if needed and save the order.
5. Review the order page to change its status, record payments, or use the Phase 2 shipment and return actions.

New orders begin pending. Stock is deducted when an order is confirmed and is restored to its fulfilment warehouse when a cancellation qualifies under the existing workflow. COD is an expected collection method; it does not count as money received until a payment is recorded.

### Pasted-message order drafts

Open **Orders → From message** (or use **Review as order** in a conversation). Paste the customer's message and choose **Extract**. The local rule-based parser can suggest details and catalogue matches, but it does not call an AI provider. Review and correct every field and variant, then explicitly save the order. Extraction alone never confirms or saves an order.

### Dashboard, reports, and exports

The dashboard summarizes order and payment activity for the selected date range. **Reports** supports filters for order search, order status, payment status, source, and date. Use the CSV/PDF actions for order and sales exports where available.

## Phase 2: operations and staff

### Staff access

The business owner opens **Staff**, creates an invitation, selects a role, and shares the generated invitation link with the staff member. The app does not send invitation email automatically. Roles include manager, order manager, inventory manager, and viewer. Staff access can be disabled or changed by the owner.

### Shipments

From an order page, an authorized user can record a **manual** courier, tracking number, tracking URL, and reference, then record manual shipment status events. These entries do not book a parcel with a courier or automatically change the order status. Live courier booking and tracking need a selected provider and account credentials.

### COD settlements

Open **Settlements** to record a courier remittance period. Enter the collected amount, transfer, deductions, and any adjustment using the screen's ledger fields. Review the calculated discrepancy and history. Settlement records are separate from customer order payments; recording a settlement does not mark orders paid.

### Returns and exchanges

Open an order and submit a return or exchange request with the reason and item quantities. Review and approve or reject the request, then record received-item inspection decisions. Restock is applied only to inspected quantities that are eligible, and duplicate completion is prevented. Refunds and additional receipts are recorded separately from the original order payment history.

## Phase 3: inventory, subscriptions, and integrations

### Warehouses and stock transfers

Open **Warehouses** to manage business locations, inspect stock by variant, and record audited adjustments. Create a transfer between warehouses, then dispatch it and mark it received as each real step occurs. Dispatch removes quantity from the source; receipt adds it to the destination. Repeating a completed transfer action does not move stock a second time.

The availability formula is `max(0, on hand − reserved − quarantined)`. The current order lifecycle deducts stock on confirmation rather than reserving it while pending.

### Subscription plans

The business owner opens **Subscription** to view the current plan and request an available plan. Free plans can activate locally. Paid requests remain pending because no payment provider is connected; the app does not mark a paid subscription active from a button or redirect.

Platform administrators manage plans, plan limits, integration availability, business suspension, and trials at `/platform` and `/platform/plans`. Platform access is a separate allowlist. To allow an existing local user, run `platform:admin:add` with that user's email; this does not create a user account.

### Inbox and social connections

Open **Inbox** to search conversations, filter by Open/Pending/Closed, read inbound messages, add internal private notes, and review a text message as an order draft. Internal notes are separate from messages. Replies are disabled.

The inbox currently has no live conversations until a WhatsApp account is connected and its verified phone-number identifier is mapped to the business. The Meta webhook endpoint is `/api/webhooks/meta`; request verification and local processing are implemented, but Meta app onboarding, token handling, callback registration, and a live provider test are still required. Instagram and Messenger are not connected.

The **Connections** screen in the separate frontend shows provider status and prerequisites. No provider keys are collected in the browser. Do not paste secrets into chat or frontend forms; configure approved provider secrets on the server only after onboarding is implemented and reviewed.

## What is not live yet

- WhatsApp/Instagram/Messenger account authorization and live message delivery.
- Outbound replies, notifications, approved templates, delivery receipts, consent controls, and follow-up automation.
- AI provider extraction. Current extraction is rule-based and requires human review.
- Courier API booking and verified tracking. Phase 2 shipment records are manual.
- Subscription payment collection. Paid plan requests remain pending.
- Inbox staff assignment, customer linking/creation, channel filters, and pagination.

The project does not invent provider success states or sample messages. See [Phase 3 status](phase-3-progress.md) and [external setup requirements](phase-3-external-dependencies.md) for the current blockers.

## Restart local services

Run each command in its own terminal from `/var/www/html/socialOrder` (or the equivalent project directory). PHP 8.4 is used by this project.

**Terminal 1 — Laravel web app and the isolated SQLite database:**

```sh
DB_CONNECTION=sqlite DB_DATABASE="$PWD/database/socialorder-phase3.sqlite" \
  php8.4 artisan serve --host=0.0.0.0 --port=8000
```

**Terminal 2 — Laravel database queue worker:**

```sh
DB_CONNECTION=sqlite DB_DATABASE="$PWD/database/socialorder-phase3.sqlite" \
  php8.4 artisan queue:work database --sleep=1 --tries=3 --timeout=60
```

**Terminal 3 — separate frontend:**

```sh
cd frontend
SOCIALORDER_BACKEND_URL=http://127.0.0.1:8000 npm run dev -- --host 0.0.0.0 --port 5173
```

Then open the links at the top of this guide. To use MySQL instead, first configure a working local database user in `.env`, then follow [installation.md](installation.md). Do not run migrations against a database with user data without confirming the target first.

## Checks performed for this local build

- Automated suite: 76 tests passed, 265 assertions.
- Laravel production asset build: passed.
- Separate frontend production build: passed.
- All migrations applied to the new SQLite database.
- Local Laravel sign-in and Vite frontend returned HTTP 200.
- No sandbox or live external provider call has been performed.
