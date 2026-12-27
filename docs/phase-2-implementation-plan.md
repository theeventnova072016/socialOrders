# SocialOrder Phase 2 Implementation Plan

The user authorized implementation of Phases 1–3. Phase 1 is already implemented; this plan extends it.

## Sequence

1. Add business-scoped role/permission checks while preserving the owner membership.
2. Add secure, expiring, single-use staff invitations and owner-controlled deactivation/role changes.
3. Extend customer details and create an editable repeat-order form prefilled from a same-business historical order; normal order validation/pricing/stock rules still apply.
4. Add provider-neutral courier settings and shipment/event history. Provide honest manual shipment entry. Do not report provider booking until a real adapter is configured.
5. Add a COD settlement ledger with per-order gross, transferred, deductions, adjustments, discrepancy, status, reference, actor, and date. Never sync courier settlement into order payments.
6. Add return/exchange cases and item rows linked to the original order. Validate prior returned quantities; record inspection/restock decisions once; keep refunds/additional receipts separate from original order payments.
7. Extend order/customer views, navigation, and dashboards with scoped operational summaries.
8. Add focused tests for tenant isolation, role permissions, duplicate/retry paths, financial separation, return quantities, and stock rollback, then full regression and asset build.

## Proposed schema

Use additive migrations only. Candidate tables: `business_invitations`, `shipments`, `shipment_events`, `courier_connections`, `cod_settlements`, `return_exchanges`, `return_exchange_items`, and `return_exchange_transactions`. Use `business_id` and same-business foreign key checks, unique invitation token hashes, unique provider event/booking IDs when supplied, decimal money, actor IDs, timestamps, and state constraints. Reuse existing business, user, customer, order, product, variant, payment, and status-history records.

## Tests

Test successful and rejected invitations, role matrices, revoked staff access, cross-tenant access, repeat-order drafts and catalog revalidation, shipment manual/provider distinction, COD discrepancy and duplicate handling, settlement/payment separation, return quantity limits, received-and-approved restock exactly once, non-resalable no-restock, and transaction rollback. Keep the configured test database isolated in SQLite.

## Blockers

Courier name, API documentation, account approval, webhook registration, and credentials are not supplied. Real API booking/tracking is therefore blocked; local manual workflows and provider-neutral interfaces must be explicit about that state.
