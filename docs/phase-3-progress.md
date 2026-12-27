# SocialOrder Phase 3 Progress

## Baseline (2026-12-27)

- Phase 1 exists; Phase 2 operational features are not present in the starting schema.
- Existing AI-related behavior is deterministic extraction of pasted text only.
- No official Meta/courier/payment credentials or provider approvals were supplied.
- Baseline frontend build and route load passed. Current verification: 60/60 tests pass (201 assertions); migrations passed on in-memory SQLite and the Vite production build passed.
- See `phase-3-assessment.md`, `phase-3-architecture.md`, and `phase-3-implementation-plan.md`.

## Status after approved implementation work (2026-12-27)

- [~] Shared integration foundation: connection rows now support a provider account identifier, encrypted credentials, scopes, expiry, and safe error code. Meta GET verification checks the configured verify token; POST checks the official `X-Hub-Signature-256` HMAC signature, stores encrypted idempotent event payloads, maps only verified phone-number IDs already linked to a connected business, and dispatches a queue job. Unmapped events are retained without tenant guessing. No OAuth/Embedded Signup or token-refresh/disconnect workflow exists yet.
- [~] WhatsApp incoming-message foundation: the queued processor creates deduplicated tenant-scoped normalized conversations and encrypted text messages, and retains media identifiers without downloading media. Local signed-request tests cover verification, encryption, idempotency, mapping, and unmapped behavior. Live webhook registration and delivery are blocked pending Meta setup.
- [ ] Instagram Messaging: blocked pending eligible account, app permissions, and credentials.
- [ ] Facebook Messenger: blocked pending eligible Page, app permissions, and credentials.
- [~] Unified inbox foundation: WhatsApp conversations can be searched, filtered by status, opened, marked open/pending/closed, and given private encrypted notes. Text messages can seed a rule-based order draft that still requires review and explicit order save. Replies, staff assignment, channel/staff filters, customer-link/create actions, pagination, and multi-channel views remain pending.
- [~] Provider-independent order-extraction interface now wraps the existing rule-based English/Roman Urdu parser, returns field confidence/missing states, matches only exact active catalogue names/SKUs and sizes/colors, and links an existing customer only after exact normalized-phone match. Merchant review remains mandatory; AI-provider execution is blocked by missing account/key.
- [ ] Consent/preferences, outbound messaging/outbox, delivery receipts, event notifications, and follow-up scheduling are not implemented; provider credentials, templates, eligibility, and consent policies are blockers.
- [~] Multi-warehouse UI and service now support locations, audited stock adjustments, idempotent transfer creation, draft cancellation, dispatch/receipt transitions, warehouse selection for orders, and stock restoration on cancellation/inspected returns. Available stock is on-hand minus reserved and quarantined. The existing order lifecycle deducts on confirmation, so reservation/release is not wired into that workflow; the transfer UI currently creates one variant per transfer. Focused warehouse tests pass.
- [~] Configurable subscription plans, merchant plan requests/history, free-plan activation, audited administrator trials, and server-side staff/product/monthly-order limits are implemented. Storage/channel limits are stored but cannot yet be enforced by the absent upload/channel workflows. Downgrade/expiry blocks new resource creation without deleting existing data.
- [ ] Live subscription payment collection: blocked pending provider eligibility/credentials; paid plan requests stay pending and do not create payment records.
- [~] Separate platform-admin allowlist, one-time CLI provisioning, protected admin routes, plan management, integration availability flags, business suspension/reactivation, trial grants, and platform audit history are implemented. The allowlist must still be provisioned by an operator.
- [~] Full automated suite passes: 76 tests, 265 assertions. Both Laravel and separate-frontend production asset builds pass. All migrations apply to a new SQLite database. Local backend and frontend login pages load. No sandbox or live Meta provider test has run.

No deployment, production migration, commit, or push is part of this work.

## Implementation snapshot

No provider integrations were connected or simulated. The webhook and inbox code is locally testable but not live-connected. WhatsApp onboarding, Instagram, Messenger, AI-provider execution, outbound notifications, follow-ups, and subscription payment collection remain blocked or unimplemented. The Phase 1 rule-based message extractor remains available for manual and inbox-seeded order review.
