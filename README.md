# SocialOrder

SocialOrder is a responsive web application for small clothing businesses in Pakistan to manage customers, products and size/color variants, social-channel orders, payments, stock, and sales reporting from one dashboard.

Phase 1 uses Laravel 13, Livewire 3, Tailwind CSS, Alpine.js, MySQL 8, Sanctum, and DomPDF. Merchants can also paste an order message into a reviewable draft; SocialOrder does not connect to WhatsApp or read incoming messages.

## Phase 1 features

- Merchant registration, login, password reset, and email verification.
- Business owner membership and shared-schema business data isolation.
- Customer management, Pakistani phone normalization, duplicate review, and order history.
- Product catalogue with custom size/color variants, prices, images, and basic stock.
- Manual orders with server-calculated totals and human-readable order numbers.
- Rule-based editable drafts from pasted English/Roman Urdu customer messages.
- Order transitions/history, confirmation stock deduction, and eligible cancellation restoration.
- COD and payment recording, partial payments, refunds, and outstanding balances.
- Database-driven sales dashboard and filtered order/sales CSV/PDF exports.
- Versioned Sanctum API at `/api/v1/` for authentication, catalog, orders, payments, and dashboard data.

## Setup

Read [installation and local development](/var/www/html/WF-Projects/docs/installation.md) for prerequisites, MySQL configuration, email setup, tests, and deployment notes.

## Architecture and delivery status

- [Architecture](/var/www/html/WF-Projects/docs/architecture.md)
- [Database schema](/var/www/html/WF-Projects/docs/database-schema.md)
- [Implementation plan](/var/www/html/WF-Projects/docs/implementation-plan.md)
- [Progress and verification](/var/www/html/WF-Projects/docs/progress.md)

The application code for Phase 1 is implemented. See progress notes for the latest verification results and workspace limitations. No deployment or production database operation has been performed.
# socialOrders
# socialOrders
