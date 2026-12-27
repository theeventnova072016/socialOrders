# SocialOrder Phase 2 Assessment

## Repository findings

The target is the existing Laravel 13.49 / PHP 8.4 / Livewire 3.8 application. Phase 1 is present in the current main branch: users own businesses through `business_users`; tenant-scoped customers, products, variants, orders, payments, and status history use `business_id`; business context is resolved by `CurrentBusiness`; money uses decimal columns and `App\\Support\\Money`; orders and payment/stock changes use domain services and transactions.

Customer details already show business-scoped order history, order count, and sales total. They do not yet create a repeat-order draft. The current `business_users.role` is a string defaulting to `owner`; there is no staff invitation lifecycle or role permission matrix. No shipment, COD settlement, return/exchange, or operational audit domain exists in the current migrations. The dashboard/reporting code is Phase 1 only.

## Phase 2 status before implementation

| Feature | Status | Findings |
| --- | --- | --- |
| Customer history | Partial | Existing order list/count/total; no last-order metric or repeat-order draft. |
| Staff and permissions | Not implemented | Owner-only settings check; no staff lifecycle or scoped abilities. |
| Shipment tracking | Not implemented | No courier adapter or credentials; provider must remain blocked until selected/configured. |
| COD reconciliation | Not implemented | No settlement ledger; must stay separate from order payments. |
| Returns/exchanges | Not implemented | No return records or idempotent restock workflow. |
| Phase 1 preservation | Existing | Core order/payment/stock services are the source of truth and must be extended without rewriting history. |

## Risks and compatibility

- Existing variant stock is a single integer. Phase 2 return restocking can use it safely only through a transactional, idempotent restock record. Phase 3 warehouses require a separate balance ledger and controlled backfill; legacy stock must not be dropped.
- Courier credentials/providers are absent. Manual shipment records can be supported, but must be labelled manual and must not change an order to dispatched or create a payment.
- COD settlement amounts must remain separate from payments. A settlement records gross courier collection, transfer, deductions, adjustments, and difference; it does not update `orders.amount_paid`.
- Return refunds/additional receipts require separate linked records and must not rewrite original order items, payment history, or status history.
- New role checks must be server-side and must not lock out the owner or expose one business to another.

## External dependencies

No courier provider or merchant API credentials were supplied. The provider-neutral boundary and manual shipment/settlement workflows can be implemented and tested locally; real booking, live tracking, and verified provider callbacks remain blocked until a courier and account access are selected.
