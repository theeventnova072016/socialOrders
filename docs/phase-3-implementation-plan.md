# SocialOrder Phase 3 Implementation Plan

The user authorized Phases 1–3. Phase 1 is already implemented; Phase 2 work is planned in `phase-2-implementation-plan.md` and must land before dependent Phase 3 features.

## Stage order

1. Finish Phase 2 staff authorization, customer repeat-order, courier/settlement/return models and tests.
2. Establish integration connection/secret storage, webhook idempotency, provider status, and audit boundaries.
3. Add normalized conversations and channel capability-aware inbox. Keep channels disconnected until official credentials/app review exist.
4. Add an AI extraction interface with the existing deterministic extractor as fallback; drafts remain editable and require explicit merchant save.
5. Add consent/preferences and an outbox/follow-up scheduler. Suppress sends unless a real approved channel/template is configured.
6. Add warehouse balances/movements/transfers with a safe legacy stock backfill and order fulfilment integration.
7. Add plans, entitlements, subscriptions, non-destructive enforcement and a separate platform-admin boundary. Keep live gateway payments blocked until provider eligibility and credentials are supplied.
8. Run focused tests, existing regression suite, build, route loading, formatting, and security/tenant review.

## Key migrations

Prefer a small number of additive migrations for integration connections/webhook receipts/conversations/messages; customer consents/outbound attempts/automation rules; warehouse/stock ledger/transfers; subscription plans/subscriptions/events; and platform-admin/audit records if no equivalent exists. Add tenant indexes, foreign keys, unique idempotency keys, retention fields, and reversible/backfill-aware migrations. Do not delete or rewrite Phase 1 history.

## External setup

No Meta, AI, courier, or payment credentials are available. Live connection, webhook, payment, and messaging acceptance criteria cannot be declared complete. Provider-independent interfaces and honest disconnected/setup-required UI are implementable locally.
