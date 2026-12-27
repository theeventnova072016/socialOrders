# SocialOrder Phase 2 Progress

## Verification

- Phase 1 and Phase 2 suite: **60 tests passed, 201 assertions**.
- Fresh in-memory SQLite migration run: passed through the Phase 2 and Phase 3 migration set.
- The isolated preview SQLite database under `/tmp/socialorder-live-preview.sqlite` has the additive migrations applied; the configured MySQL database was not touched.
- `npm run build`: passed.
- `php8.4 vendor/bin/pint`: passed on changed PHP files.
- `git diff --check`: passed.

## Feature status

- [x] Owner-controlled staff access: seven-day single-use hashed invitations, invitee-email check, copyable invite link, role changes, activation/deactivation, and activity audit records. The app does not send invite emails; the owner sends the generated link.
- [x] Customer purchase history and repeat-order draft: shows item quantities and dates; copies into an unsaved draft using current active variant prices and omits unavailable variants.
- [~] Courier shipments: manual records, tracking links, event history, manually entered statuses, duplicate active shipment protection. Status changes never mutate order status. Real provider booking, verified tracking, credentials UI, and webhooks remain blocked because no courier provider/account credentials were supplied.
- [x] COD settlement ledger UI: courier/date/status filters, separate collection/transfer/deduction/adjustment fields, explicit balancing formula, discrepancy display, history, and idempotent entry keys. Settlement records never create or change order payments.
- [~] Returns/exchanges: request, approve/reject, receive/inspect, complete, same-business replacement variant selection, quantity limits, separate pending refund/additional-payment entries, explicit paid confirmation, and one-time inspected restock. Exchange fulfillment itself does not reserve/deduct replacement stock; settlement/refund actions are manually recorded.
- [~] Dashboard/report access: financial report and exports are permission-gated, and Viewer roles do not receive order/customer financial details. New shipment/settlement/return metrics are not yet added to dashboard reports.
- [x] Business role permissions are enforced through model-specific policies and server-side action checks. Deactivated memberships are blocked, owner access is protected, and sensitive payment/settlement actions are owner-only.

## Remaining Phase 2 work

- Select/configure a real courier and implement its official API adapter, secret management UI, authenticated webhook/polling, and provider tests.
- Implement automated email delivery for staff invitation links if desired.
- Complete replacement-order stock fulfillment and any agreed refund/accounting policy.
- Add dashboard/report summaries for shipment, settlement, and return activity.
- Add broader concurrency and cross-tenant route/action tests for every new UI action.

No deployment, production migration, commit, or push is part of this work.
