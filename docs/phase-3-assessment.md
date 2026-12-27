# SocialOrder Phase 3 Assessment

## Actual starting state

The existing app is a Laravel 13.49 / PHP 8.4 / Livewire 3.8 modular monolith with a session UI, Sanctum API, business-scoped Phase 1 data, transactional order/payment/stock services, and a deterministic pasted-message extractor. Phase 2 operational tables are not present at baseline. The existing `jobs` infrastructure is available, but no provider webhook, channel connection, inbox, warehouse, subscription, or platform-admin domain exists.

The active business is resolved from the authenticated user's membership. Existing roles are not yet a complete staff permission system, and no platform-level authorization boundary exists.

## Status by capability

| Capability | Status at assessment | Dependency |
| --- | --- | --- |
| WhatsApp Cloud API | Blocked | Meta app, eligible business account, permissions/review, tokens, webhook URL and signing configuration. |
| Instagram Messaging | Blocked | Eligible professional account, Meta app permissions/review, tokens and webhook setup. |
| Facebook Messenger | Blocked | Eligible Page, Meta app permissions/review, tokens and webhook setup. |
| AI extraction | Partial | Rule-based extractor exists; no AI provider or credentials. |
| Outbound messaging/follow-ups | Blocked | Official connected channel, templates/consent and provider credentials. |
| Unified inbox | Not implemented | Depends on verified inbound events and normalized conversation storage. |
| Warehouses | Not implemented | Existing stock is a single per-variant quantity; additive migration/backfill needed. |
| SaaS subscriptions | Not implemented | Plan/entitlement domain is possible; live payments need an eligible provider and credentials. |
| Platform administration | Not implemented | Must use an explicit platform-admin allowlist/role separate from merchant membership. |

## Baseline validation

`npm run build` and route loading passed. The full test suite ran with an ephemeral test-only application key: 49/50 passed; the remaining root-route example assertion is stale because Phase 1 changed `/` to redirect to the auth/dashboard flow. Running without the process key produces `MissingAppKeyException` in tests. No production DB operation was run.

## Risks

- Do not replace current payment or inventory records. Add separate event, movement, and subscription records.
- A warehouse backfill must preserve current `product_variants.stock_quantity` and have an explicit primary warehouse per business.
- No external integration may be called or marked connected without a real official account, credentials, and verified provider result.
- Subscription expiry/downgrade must be non-destructive and cannot be based on an unverified callback.
- Platform admins must be configured explicitly; no merchant owner or demo account is made a platform admin by default.
