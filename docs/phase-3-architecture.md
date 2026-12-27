# SocialOrder Phase 3 Architecture

## Tenant boundary

Continue the existing shared-schema model and resolve business ownership through authenticated `business_users` membership and `CurrentBusiness`. New merchant records carry `business_id`. Every UI action, API operation, export, job, webhook mapping, and file access scopes by server-verified business context. Platform administration uses a separate allowlist/ability and never inherits merchant-owner access.

## Provider-independent integration boundary

Keep provider connections, encrypted secrets, authorization state, webhook receipts, normalized conversations/messages, AI extraction attempts, outbound attempts, and scheduled follow-ups as separate concerns. The Meta endpoint is `/api/webhooks/meta`: GET validates the configured Meta challenge token; POST validates `X-Hub-Signature-256` against the raw request body, persists an encrypted event with a unique provider/fingerprint, and queues processing only when the phone number ID matches an existing connected integration row. The worker scopes all writes to the mapped business, deduplicates provider message IDs, encrypts message text, and stores media IDs only. Unmapped events are encrypted and retained for seven days; completed event payloads are cleared. With no credentials/app setup supplied, connection status stays not configured; no event or message is fabricated.

The inbox reads only the current business conversations. Notes use a separate encrypted table. Creating an order draft transfers the latest inbound text through a server session into the existing rule-based extractor; the merchant must review and explicitly save the order. No outbound provider client is implemented.

## Inventory and financial boundaries

Phase 1 `product_variants.stock_quantity` remains intact during warehouse migration. New warehouses, per-warehouse balances, immutable stock movements, and transfer records become the source for warehouse operations after a transactional backfill. Returns/restocks and order fulfilment update the ledger exactly once.

COD settlement and return/exchange transactions stay distinct from order payments. A courier delivery or transfer does not mark an order paid. Subscription transactions remain separate from merchant sales.

Warehouse availability is `max(0, on_hand - reserved - quarantined)`. The current order workflow does not reserve stock while pending; it deducts from the selected fulfilment warehouse when confirmed, then restores that same warehouse if cancelled. Transfers deduct source stock at dispatch and add destination stock at receipt; their unique idempotency key and locked state transition prevent repeating those operations. Legacy `product_variants.stock_quantity` remains the business-wide sum used by existing screens and APIs.

## Subscription and platform administration

Plans and entitlements are local domain records, enforced server-side. Live payment collection is blocked until an eligible provider/account and credentials are confirmed. Expiry uses non-destructive restriction/grace behavior. Platform admin access is configured separately and audited; it is not inferred from `business_users.role`.

## Background work

Use the existing Laravel queue for idempotent webhook processing, message dispatch, follow-up evaluation, and subscription notifications once real providers are configured. Keep provider network calls out of synchronous webhook responses. Retry states must not duplicate messages or records.
