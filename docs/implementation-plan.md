# SocialOrder Phase 1 Implementation Plan

## Product shape

SocialOrder Phase 1 is a responsive, browser-based multi-tenant SaaS website. The specified primary interface is a Laravel Livewire dashboard with Tailwind CSS and Alpine.js as needed. It is not a separate native iOS or Android app, and the prompt explicitly says not to build a separate frontend application. The REST API under `/api/v1/` is a supporting interface, not a second client product.

## Repository inspection (2026-12-26)

This is an existing Laravel project, not an empty repository. Composer declares Laravel 13, Livewire 3, Sanctum, and DomPDF. The lock file resolves Laravel 13.49.0, Livewire 3.8.15, Sanctum 4.5.0, and DomPDF 3.1.2. Tailwind and Vite are already configured. Existing work includes business/customer/product/order/payment models and migrations; domain services for registration, customers, products, orders, stock, payments, dashboard metrics, and WhatsApp text extraction; enums; current-business middleware; a tenant policy; API/page route declarations; and starter authentication templates/tests.

The UI route declarations refer to many missing Livewire classes, and API/export routes refer to controller classes that are not present. No feature UI or feature-specific tests were found. The repository's `docs/` directory had no files at inspection time. The root `.git` directory is empty, so Git status, diffs, and tracked/untracked state cannot be established.

Environment observations:

- `php` resolves to PHP 8.1.34, but PHP 8.4.28 and 8.5.13 are installed and the lock/vendor platform check requires PHP >= 8.4.1. Use the explicit `php8.4` executable for project commands unless the shell is reconfigured.
- Composer 2.7.7 and Node 22.22.1 / npm 9.2.0 are available.
- `pdo_mysql`, `pdo_sqlite`, and `bcmath` are present in PHP 8.4. The MySQL client is 8.4.13; the local MySQL server is not responding.
- `phpunit.xml` uses SQLite in memory and is runnable under PHP 8.4. The `.env.example` application database was updated to the requested MySQL 8 target; the actual `.env` was not read or changed.
- The project declares PHP `^8.3`; locked dependencies are stricter in practice. No `.env` values are included here.

## Existing work to retain

Preserve the existing domain model and service layer where it meets the specification. During implementation, first verify and repair gaps in these services rather than replacing them. Existing database migrations already represent most requested entities, decimal monetary columns, business ownership, payment records, snapshots, status history, and stock deduction tracking. Existing routes outline the requested browser/API flows but currently need their target classes implemented.

Important review items for implementation include making every child lookup and mutation explicitly business-scoped (including product variants, order items, payments, and status transitions); reviewing business membership resolution; validating same-business relationships at service boundaries; reviewing concurrent inventory/payment behavior for MySQL; and matching migration constraints to those guarantees. These are planned verification/fix items, not claims that existing services are already safe.

## Architecture

- Modular monolith in the existing Laravel application.
- Laravel authentication and Livewire pages for registration/login, dashboard, customers, products, orders, reports, and business settings.
- `business_users` remains the membership boundary. Phase 1 creates an owner membership; no staff UI or staff permissions.
- Resolve the current business from the authenticated user's authorized membership, never request input. Scope all tenant-owned reads, writes, exports, and API endpoints to that business and authorize record access server-side.
- Keep business rules in the existing domain services and focused form/request validation; keep Livewire components/controllers thin.
- Use decimal database fields and the existing safe money helper for all monetary calculations.
- Use database transactions and row locking/constraints for order numbering, confirmation/cancellation stock operations, and payment recording.
- Use rule-based, editable WhatsApp message parsing only. Keep the raw message on the saved order; do not connect messaging APIs or use AI extraction.
- Use Laravel streamed CSV downloads and the existing DomPDF dependency for filtered, tenant-scoped PDF reports.
- Keep the API under `/api/v1/` and implement only the useful authenticated flows declared in the existing routes.
- Default business/report timezone remains `Asia/Karachi`; keep it configurable per business.

## Build sequence after approval

### Milestone 0 — Runtime and foundation

1. Confirm the PHP 8.5 execution path for Composer and Artisan; satisfy the repo's Laravel Boost setup instruction before application changes.
2. Make a safe local database/test configuration usable (prefer restoring SQLite support for the configured isolated test suite, or configure a dedicated non-production MySQL test database).
3. Inspect current routes, schemas, services, and authentication behavior with the working runtime; fix only concrete foundation gaps.
4. Verify registration creates user, business, and owner membership atomically; verify password reset, login/logout, and verification flow.
5. Add/repair tenant isolation tests before exposing the modules.

Acceptance: a merchant can register/login, receive a business, and cannot retrieve or mutate another business's records by changing IDs or request payloads.

### Milestone 1 — Customers

Build responsive list/search/filter/pagination, create/edit/detail/delete-when-allowed screens. Retain original phone display while normalizing Pakistani phone numbers. Handle duplicates by showing the existing customer for merchant review. Add order history, order count, and purchase total from real data.

Acceptance: complete validated customer CRUD and cross-tenant denial, duplicate handling, and customer summary behavior.

### Milestone 2 — Products and variants

Build product list/search/create/edit/deactivate and variant forms for custom size/color combinations, SKU, price overrides, and stock. Add secure optional image validation/storage. Preserve variants referenced by order history; deactivate instead of deleting where needed.

Acceptance: product/variant actions persist; every selected variant is owned by the active business and its parent product; invalid prices/files/stock are rejected.

### Milestone 3 — Manual orders and order detail

Build order create/edit/list/detail screens, customer selection/inline customer creation, multiple variant lines, filters, and human-readable per-business numbering. Calculate all prices/totals server-side and snapshot product details. Pending orders do not deduct stock; initial confirmed orders do.

Acceptance: malicious client totals are ignored; transaction rollback leaves no partial order; insufficient stock and cross-tenant customer/variant IDs are rejected.

### Milestone 4 — Status and inventory lifecycle

Implement the permitted transition graph, status history, notes, and transactional stock handling. Deduct exactly once upon confirmation and restore only on a valid cancellation when a deduction exists. Review row locks and database behavior under MySQL.

Acceptance: valid/invalid transitions and repeat transitions behave correctly; concurrent/duplicate confirmation cannot double deduct; eligible cancellation restores once.

### Milestone 5 — Payments and dashboard

Build payment entry and balance/status display. COD remains expected collection, never a successful payment. Compute dashboard metrics from scoped records, excluding cancelled sales and refunded collections, with business timezone/date filters and clear separation of order value vs collected amounts.

Acceptance: partial/full payments, overpayment rejection, refund semantics, outstanding balance, and dashboard totals agree with recorded orders and payments.

### Milestone 6 — Message-to-order draft

Build paste/extract/review/edit/match/save workflow around the existing rule-based extractor. Keep all extracted values editable and unverified until merchant confirmation; unresolved catalogue matches remain visibly unresolved. Preserve original text on the order.

Acceptance: representative English and Roman Urdu cases are covered by tests; extraction never silently creates/confirms an order and never claims to read incoming WhatsApp messages.

### Milestone 7 — Exports and API

Implement filter-consistent order CSV/PDF and sales CSV/PDF. Stream large CSV responses. Add/complete the versioned API endpoints declared by the project with consistent responses, validation, auth, and tenant scoping.

Acceptance: filters match the UI, exports contain requested fields and PKR formatting, and cross-business records never appear.

### Milestone 8 — Responsive and security review, docs

Review desktop/mobile page behavior, form errors, empty/loading states, authorization, uploads, status/payment edge cases, and query efficiency. Complete focused feature/unit tests and the full suite. Finish setup/deployment instructions and update progress with tested, blocked, and known limitations.

Acceptance: every Phase 1 criterion in the supplied specification is implemented and verified; exclusions remain out of scope.

## Likely application files

Expected additions include Livewire components under `app/Livewire/{Customers,Products,Orders,Reports,Settings}`, their Blade views under `resources/views/livewire/`, missing API/export controllers and validation types under `app/Http/Controllers` / `app/Http/Requests`, policies or tenant-scoping helpers where the audit shows a gap, migrations only for demonstrated schema gaps, and feature/unit tests under `tests/Feature` and `tests/Unit`. Existing service/model/route/config files will be edited only where concrete gaps are confirmed. Documentation files are listed below.

Likely setup/config files: `composer.json` / `composer.lock` for Boost required by repository setup instructions, and environment/test configuration only if needed to use an isolated safe database. No production environment, database, or deployment operation is part of this plan.

## Dependencies

Current dependencies already cover Laravel, Livewire/Volt, Sanctum, and PDF generation. Do not add a frontend framework or duplicate PDF package. The repository setup instructions require installing Laravel Boost before application changes; do this after approval using PHP 8.5. Add no other package unless an inspected requirement cannot be met with the existing stack.

## Verification strategy

Use focused Laravel feature/unit tests for each milestone, then the full suite at milestones and completion. Cover registration/membership, tenant isolation, customer/product CRUD, server-calculated orders, extraction, transition and inventory rules, payments, dashboard calculations, and filtered CSV/PDF exports. Run the Vite production build and review diffs. Do not run destructive migration/reset commands or point tests at production data. At inspection time, tests could not be executed: default `php` is too old, and PHP 8.5 lacks `pdo_sqlite`; the MySQL service is stopped.

## Explicitly out of scope

Native mobile app, separate JavaScript frontend, staff accounts/permissions, courier booking/tracking/settlement, automated WhatsApp/Instagram/Facebook messaging, AI extraction, subscriptions/payment gateway, warehouses, advanced inventory movements, and deployment/publishing.

## Approval and implementation status

The user approved this plan on 2026-12-26. The Phase 1 modules and documentation have been implemented in this workspace. The full SQLite test suite, Pint, route loading, Blade compilation, frontend build, Composer validation, and dependency update checks passed; consult `docs/progress.md` for exact results and environment limits. No production migration, deployment, commit, or push has been performed.
