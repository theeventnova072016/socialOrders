# SocialOrder Phase 3 External Dependencies

Checked 2026-12-27. No secrets or credentials are recorded here. Meta's signed webhook code is implemented and locally tested; no public callback or live provider account has been configured. The exact setup must be completed in the Meta developer/business consoles and reviewed against the current account-specific permissions before use.

| Area | Official source | Needed before live support | Current state |
| --- | --- | --- | --- |
| WhatsApp Cloud API | [Meta WhatsApp Cloud API](https://developers.facebook.com/docs/whatsapp/cloud-api/), [Meta webhook setup](https://developers.facebook.com/docs/graph-api/webhooks/getting-started) | Meta app, eligible business/WABA and phone number, required permissions/review, app secret, verify token, secure access-token onboarding, public HTTPS webhook and subscribed events. | Signed verification/ingest and local normalized inbox foundation implemented. No app/account/secrets/callback supplied; onboarding and live verification blocked. Set `META_APP_SECRET` and `META_WEBHOOK_VERIFY_TOKEN` server-side only after app setup. |
| Instagram Messaging | [Meta Instagram Platform](https://developers.facebook.com/docs/instagram-platform/) | Eligible professional account/Page linkage, Meta app permissions/review, public HTTPS webhook and token setup. | Not supplied; disconnected/blocked. |
| Facebook Messenger | [Meta Messenger Platform](https://developers.facebook.com/docs/messenger-platform/) | Eligible Page, app permissions/review, page token and webhook setup. | Not supplied; disconnected/blocked. |
| Couriers | Provider must be selected before a provider adapter can be verified. | Provider's official API docs, merchant account, credentials, booking/tracking/COD capabilities, sandbox or test access, webhook details. | No provider selected; manual workflow only. |
| AI extraction | Provider not selected. Existing rule-based extractor is available. | Official API docs, account/key, data-processing/retention decision, request limits and error behavior. | No provider/key; deterministic fallback only. |
| Subscription payments | Provider not selected. | Official Pakistan merchant eligibility, settlement/recurring-payment capabilities, account approval, credentials, webhook verification and reconciliation policy. | No provider/key; live collection blocked. |

Operational configuration must use server-side environment/secret storage. Tokens and signing secrets must never be returned to the browser or included in logs/docs. Public HTTPS and provider callback registrations are required for real webhook tests. No sandbox or live provider call has been performed.
