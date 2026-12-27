# SocialOrder Phase 1 Database Schema

## Existing schema observed

The current migration set already defines the principal Phase 1 tables. Money is stored with decimal columns. Tenant-owned business records include `business_id`; a separate `business_users` pivot models memberships. Orders have snapshots, payment rows, status history, and a stock-deduction timestamp. The plan is to retain this schema and introduce migrations only for a verified gap after the code audit.

## Table map

| Table | Purpose and key fields | Ownership / constraints |
| --- | --- | --- |
| `users` | Merchant identity, email verification, password | Unique email; Laravel authentication |
| `businesses` | Business profile, owner, slug, timezone, currency, order sequence | `owner_id` references users; unique slug |
| `business_users` | User-to-business membership and role | Unique `(business_id, user_id)`; Phase 1 role is owner |
| `customers` | Name, display phone, normalized phone, WhatsApp, email, city, address, notes | `business_id`; unique `(business_id, normalized_phone)` |
| `products` | Name, business SKU, description/category/image, base and cost prices, status | `business_id`; unique `(business_id, sku)` |
| `product_variants` | Product size/color, optional SKU and override price, stock, status | `business_id`, parent product; unique product/size/color and business/SKU |
| `orders` | Business/customer, public order number, source/date, totals, payment and order states, delivery/message/notes, inventory marker | Unique `(business_id, order_number)`; indexed by tenant and common filters |
| `order_items` | Product/variant references plus name/variant/SKU snapshots, quantity, unit price, subtotal | `business_id`, order; decimal unit/subtotal |
| `payments` | Amount, method, reference, date, status, notes | `business_id`, order; decimal amount |
| `order_status_histories` | Previous/new state, actor, notes, timestamp | `business_id`, order, optional user actor |
| `cache`, `jobs`, `personal_access_tokens` | Laravel infrastructure | Framework-owned; tokens belong to users |

## Relationships

- `User` many-to-many `Business` via `business_users`; a business belongs to its owner.
- `Business` has many customers, products, and orders.
- `Product` has many variants; variant belongs to a product and business.
- `Customer` has many orders.
- `Order` belongs to a customer and has many items, payments, and status histories.
- Order items reference product/variant where retained and preserve text snapshots independently of later catalog edits.
- Status history references the user who changed the state when available.

## Schema review checklist before implementation

- Enforce and test that a variant's product, order's customer, order item's order/product/variant, payment's order, and status history's order all belong to the same business. Existing independent foreign keys alone do not prove matching `business_id` values.
- Review index coverage for filtered order dates/status/source and customer/product searches.
- Review uniqueness rules for nullable variant SKUs on both MySQL and SQLite-compatible test setups.
- Review order number sequence locking/concurrency and ensure the sequence remains per-business.
- Keep money columns decimal and prevent negative values in service validation; add database checks only where supported consistently by the deployment DB.
- Never remove snapshot or payment history to make catalog/order edits easier.

## Database environment

The specification targets MySQL 8. The local MySQL client/driver are present, but no local MySQL server was responding during inspection. The application `.env.example` now targets MySQL 8; PHPUnit continues to use isolated in-memory SQLite through PHP 8.4's available `pdo_sqlite` extension. Never run a destructive reset against a non-test database.
