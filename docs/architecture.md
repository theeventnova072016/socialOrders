# SocialOrder Phase 1 Architecture

## Product and runtime

SocialOrder Phase 1 is a browser-based responsive SaaS website. Laravel serves the application; Livewire renders interactive server-driven screens; Tailwind CSS provides styling, with Alpine.js only for small client-side interactions. The versioned REST API supports integrations and clients but does not replace the primary Livewire UI. A separate native mobile app and separate SPA are outside Phase 1.

## Application boundaries

- **Authentication:** Laravel session auth, registration, password reset, and email verification. Registration delegates business setup to `RegistrationService` and creates the owner membership in the same transaction.
- **Tenant context:** authenticated user's authorized `business_users` membership resolves the active business. Never accept a tenant ID as authority from form, query, or API input.
- **UI:** thin Livewire components for customer, catalog, order, report, and settings workflows. Validation and authorization happen server-side on every action, including Livewire actions.
- **Domain services:** existing services own registration, customer normalization/duplicate checks, product/variant synchronization, order pricing/status, stock, payments, dashboard aggregation, and message extraction. Audit their tenant constraints and transactional behavior before reuse.
- **Persistence:** shared database/schema with `business_id` on tenant-owned tables. Use Eloquent relationships, scoped queries, policies, foreign keys, and indexes together; no single layer is treated as the only tenant boundary.
- **API:** `/api/v1/`, protected with Sanctum for authenticated business operations, consistent JSON errors/status codes, throttled auth routes, and the same domain services and tenant checks as the UI.
- **Exports:** reuse the same validated filters and business-scoped query objects as the screen. Stream CSV; render PDF with the already-installed DomPDF package.

## Critical invariants

1. Authenticated user membership determines business context. The owner account is a member through `business_users`.
2. Each selected customer, product, variant, order, payment, and export row belongs to that context. Parent/child IDs are checked as a same-business set.
3. Monetary values use decimal columns and safe decimal arithmetic, never binary floating point.
4. Order totals and line prices are recalculated on the server. Order item snapshots retain historical labels/prices.
5. Pending orders do not reserve/deduct inventory. Confirmation deducts once inside a transaction; eligible cancellation restores only if previously deducted.
6. COD is expected collection and does not count as a payment. Only successful payment records count as collected; refunds are excluded from net collected amount.
7. Status transitions follow the explicit enum graph and every transition creates history.
8. Pasted WhatsApp text is a user-provided string parsed by deterministic rules. Extracted values are editable and require human review before saving.

## Operational assumptions to resolve during foundation

Use PHP 8.4 explicitly unless the runtime selection is changed; the current default `php` is 8.1. The checked-in test configuration uses in-memory SQLite, available through PHP 8.4's `pdo_sqlite`. The application `.env.example` targets MySQL 8. Do not use a production database for tests or local migration experiments.
